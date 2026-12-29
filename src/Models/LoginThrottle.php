<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use Throwable;

/**
 * Limitation des tentatives de connexion (EF-02).
 *
 * Deux compteurs indépendants :
 * - compte + adresse IP : un tiers ne peut pas bloquer le titulaire, qui se connecte d'une autre adresse ;
 * - adresse IP seule : empêche d'essayer un mot de passe sur de nombreux comptes. Son seuil est plus
 *   élevé, car un établissement partage souvent une seule adresse.
 *
 * Sur un compte, l'essai est compté AVANT la vérification du mot de passe : des requêtes simultanées
 * ne peuvent donc pas dépasser le seuil. Pour l'adresse, seuls les échecs réels comptent.
 */
final class LoginThrottle
{
    public const MAX_PER_ACCOUNT = 5;
    public const MAX_PER_IP = 30;
    public const WINDOW_SECONDS = 900; // 15 minutes

    /**
     * Vérifie que l'adresse n'est pas bloquée, puis compte un essai sur ce compte depuis cette adresse.
     *
     * @return array{blocked: bool, account_limit_reached: bool, failures: int}
     */
    public static function reserve(?string $ip, ?int $userId, string $identifier): array
    {
        $accountState = self::isIpBlocked($ip)
            ? ['allowed' => false, 'failures' => 0]
            : self::hit(self::accountKey($ip, $userId, $identifier), $userId, self::MAX_PER_ACCOUNT, true);

        return [
            'blocked' => !$accountState['allowed'],
            'account_limit_reached' => $accountState['allowed'] && $accountState['failures'] >= self::MAX_PER_ACCOUNT,
            'failures' => $accountState['failures'],
        ];
    }

    /**
     * Compte un échec réel pour l'adresse, une fois le mot de passe refusé : de nombreux collègues
     * qui se connectent au même moment depuis l'établissement ne sont donc jamais bloqués.
     *
     * @return bool true si cet échec vient d'atteindre le seuil de l'adresse
     */
    public static function recordIpFailure(?string $ip): bool
    {
        $state = self::hit(self::ipKey($ip), null, self::MAX_PER_IP, false);
        return $state['allowed'] && $state['failures'] >= self::MAX_PER_IP;
    }

    /**
     * Après une connexion réussie, le compteur du compte repart à zéro ; celui de l'adresse est conservé.
     */
    public static function succeed(?string $ip, int $userId): void
    {
        $stmt = Database::connection()->prepare('DELETE FROM login_throttle WHERE throttle_key = :throttle_key');
        $stmt->execute(['throttle_key' => self::accountKey($ip, $userId, '')]);
    }

    /**
     * Lève les blocages d'un compte sur toutes les adresses (mot de passe changé ou réinitialisé).
     */
    public static function clearUser(int $userId): void
    {
        $stmt = Database::connection()->prepare('DELETE FROM login_throttle WHERE user_id = :user_id');
        $stmt->execute(['user_id' => $userId]);
        self::clearPasswordCheck($userId);
    }

    /**
     * Compte un essai du mot de passe actuel sur la page /password (par compte, quelle que soit l'adresse).
     *
     * @return array{allowed: bool, failures: int, expires: int}
     */
    public static function reservePasswordCheck(int $userId): array
    {
        return self::hit(self::passwordKey($userId), null, self::MAX_PER_ACCOUNT, true);
    }

    public static function clearPasswordCheck(int $userId): void
    {
        $stmt = Database::connection()->prepare('DELETE FROM login_throttle WHERE throttle_key = :throttle_key');
        $stmt->execute(['throttle_key' => self::passwordKey($userId)]);
    }

    /**
     * Calcule l'état d'un compteur après un nouvel essai.
     *
     * Un essai refusé ne prolonge pas le blocage. Avec $sliding, chaque échec prolonge le délai
     * (échecs consécutifs) ; sinon la fenêtre part du premier échec.
     *
     * @return array{allowed: bool, failures: int, expires: int}
     */
    public static function next(int $failures, int $expires, int $now, int $max, bool $sliding): array
    {
        if ($expires <= $now) {
            $failures = 0;
        }
        if ($failures >= $max) {
            return ['allowed' => false, 'failures' => $failures, 'expires' => $expires];
        }

        $failures++;
        $restart = $failures === 1 || $sliding || $failures >= $max;

        return [
            'allowed' => true,
            'failures' => $failures,
            'expires' => $restart ? $now + self::WINDOW_SECONDS : $expires,
        ];
    }

    /**
     * Regroupe une adresse IPv6 par réseau /64 : un même abonné en change librement.
     */
    public static function normalizeIp(?string $ip): string
    {
        $binary = $ip !== null && filter_var($ip, FILTER_VALIDATE_IP) !== false ? inet_pton($ip) : false;
        if ($binary === false) {
            return 'inconnue';
        }
        if (strlen($binary) === 16) {
            // IPv4 écrite en IPv6 (::ffff:a.b.c.d) : même adresse que sa forme IPv4.
            if (str_starts_with($binary, str_repeat("\0", 10) . "\xFF\xFF")) {
                return (string) inet_ntop(substr($binary, 12));
            }
            return bin2hex(substr($binary, 0, 8)) . '/64';
        }

        return (string) inet_ntop($binary);
    }

    private static function ipKey(?string $ip): string
    {
        return hash('sha256', 'ip|' . self::normalizeIp($ip));
    }

    private static function passwordKey(int $userId): string
    {
        return hash('sha256', 'motdepasse|' . $userId);
    }

    private static function accountKey(?string $ip, ?int $userId, string $identifier): string
    {
        $account = $userId !== null ? 'id:' . $userId : 'nom:' . mb_strtolower($identifier, 'UTF-8');
        return hash('sha256', 'compte|' . self::normalizeIp($ip) . '|' . $account);
    }

    /**
     * @return array{allowed: bool, failures: int, expires: int}
     */
    private static function hit(string $key, ?int $userId, int $max, bool $sliding): array
    {
        $pdo = Database::connection();
        $now = time();

        $pdo->beginTransaction();
        try {
            // L'upsert crée la ligne ou la verrouille : les essais simultanés passent un par un.
            $lock = $pdo->prepare(
                'INSERT INTO login_throttle (throttle_key, user_id, failures, expires_at)
                 VALUES (:throttle_key, :user_id, 0, :expires_at)
                 ON DUPLICATE KEY UPDATE throttle_key = VALUES(throttle_key)'
            );
            $lock->execute([
                'throttle_key' => $key,
                'user_id' => $userId,
                'expires_at' => date('Y-m-d H:i:s', $now),
            ]);

            $select = $pdo->prepare('SELECT failures, expires_at FROM login_throttle WHERE throttle_key = :throttle_key');
            $select->execute(['throttle_key' => $key]);
            /** @var array{failures: int|string, expires_at: string} $row */
            $row = $select->fetch();

            $state = self::next((int) $row['failures'], (int) strtotime($row['expires_at']), $now, $max, $sliding);
            if ($state['allowed']) {
                $update = $pdo->prepare(
                    'UPDATE login_throttle SET failures = :failures, expires_at = :expires_at WHERE throttle_key = :throttle_key'
                );
                $update->execute([
                    'failures' => $state['failures'],
                    'expires_at' => date('Y-m-d H:i:s', $state['expires']),
                    'throttle_key' => $key,
                ]);
            }
            $pdo->commit();
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $exception;
        }

        if ($state['allowed'] && $state['failures'] === 1) {
            self::purge($now);
        }

        return $state;
    }

    private static function isIpBlocked(?string $ip): bool
    {
        $stmt = Database::connection()->prepare(
            'SELECT 1 FROM login_throttle WHERE throttle_key = :throttle_key AND failures >= :max_failures AND expires_at > :now'
        );
        $stmt->execute([
            'throttle_key' => self::ipKey($ip),
            'max_failures' => self::MAX_PER_IP,
            'now' => date('Y-m-d H:i:s'),
        ]);

        return $stmt->fetchColumn() !== false;
    }

    /** Supprime les compteurs périmés depuis une heure ; un échec du ménage n'empêche pas la connexion. */
    private static function purge(int $now): void
    {
        try {
            $stmt = Database::connection()->prepare('DELETE FROM login_throttle WHERE expires_at < :limit_date');
            $stmt->execute(['limit_date' => date('Y-m-d H:i:s', $now - 3600)]);
        } catch (Throwable $exception) {
            error_log('[LoginThrottle::purge] ' . $exception->getMessage());
        }
    }
}
