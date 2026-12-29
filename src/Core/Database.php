<?php

declare(strict_types=1);

namespace App\Core;

use DateTimeImmutable;
use DateTimeZone;
use PDO;
use PDOException;
use Throwable;

require_once __DIR__ . '/Connection.php';

/**
 * Gestionnaire de connexion PDO MySQL (InnoDB, utf8mb4).
 * Requêtes préparées natives, exceptions activées, fuseau horaire aligné.
 */
final class Database
{
    private static ?PDO $instance = null;

    private function __construct()
    {
    }

    public static function connection(): PDO
    {
        if (self::$instance instanceof PDO) {
            return self::$instance;
        }

        $host = (string) config('db.host', '127.0.0.1');
        $port = (string) config('db.port', '3306');
        $name = (string) config('db.name', 'gestion');
        $user = (string) config('db.user', '');
        $password = (string) config('db.password', '');
        $charset = (string) config('db.charset', 'utf8mb4');

        $dsn = sprintf(
            'mysql:host=%s;port=%s;dbname=%s;charset=%s',
            $host,
            $port,
            $name,
            $charset
        );

        $options = [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ];

        $pdo = new Connection($dsn, $user, $password, $options);
        // Exécuté ici : la constante PDO::MYSQL_ATTR_INIT_COMMAND est dépréciée depuis PHP 8.5.
        $pdo->exec('SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci');
        self::applyTimezone($pdo);

        self::$instance = $pdo;

        return self::$instance;
    }

    /**
     * Vérifie la disponibilité de la base pour la route /health.
     * Ne retourne jamais d'identifiant ni de message interne en production.
     *
     * @return array{ok: bool, database: string, latency_ms: float, timezone: string, error?: string}
     */
    public static function checkHealth(): array
    {
        $startedAt = microtime(true);
        $timezone = (string) config('app.timezone', 'UTC');

        try {
            $pdo = self::connection();
            $statement = $pdo->query('SELECT 1 AS ok');
            $result = $statement !== false ? $statement->fetch() : false;
            $latencyMs = round((microtime(true) - $startedAt) * 1000, 2);

            if (!is_array($result) || (int) ($result['ok'] ?? 0) !== 1) {
                return [
                    'ok' => false,
                    'database' => 'unreachable',
                    'latency_ms' => $latencyMs,
                    'timezone' => $timezone,
                    'error' => 'Réponse inattendue de la base de données.',
                ];
            }

            return [
                'ok' => true,
                'database' => 'ok',
                'latency_ms' => $latencyMs,
                'timezone' => $timezone,
            ];
        } catch (PDOException|Throwable $exception) {
            error_log('[Database::checkHealth] ' . $exception->getMessage());
            $latencyMs = round((microtime(true) - $startedAt) * 1000, 2);

            $payload = [
                'ok' => false,
                'database' => 'error',
                'latency_ms' => $latencyMs,
                'timezone' => $timezone,
                'error' => 'Connexion à la base de données impossible.',
            ];

            if ((string) config('app.env', 'production') !== 'production') {
                $payload['detail'] = $exception->getMessage();
            }

            return $payload;
        }
    }

    /**
     * Exécute un traitement dans une transaction ; toute exception annule l'ensemble.
     */
    public static function transaction(callable $work): mixed
    {
        $pdo = self::connection();
        $pdo->beginTransaction();
        try {
            $result = $work();
            $pdo->commit();
            return $result;
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $exception;
        }
    }

    /**
     * Exécute une action et l'inscrit au journal dans la même transaction (EF-34) :
     * sans trace, l'action est annulée. $audit reçoit le résultat de l'action.
     * Une action qui retourne false n'a rien modifié : elle n'est pas journalisée.
     */
    public static function audited(callable $action, callable $audit): mixed
    {
        return self::transaction(static function () use ($action, $audit): mixed {
            $result = $action();
            if ($result !== false) {
                $audit($result);
            }
            return $result;
        });
    }

    /**
     * Reconnaît un doublon ou un lien refusé par la base, même enveloppé dans une autre exception.
     * Cela arrive lorsque deux demandes simultanées passent toutes les deux les contrôles.
     */
    public static function isIntegrityConflict(Throwable $exception): bool
    {
        for ($current = $exception; $current !== null; $current = $current->getPrevious()) {
            if ($current instanceof PDOException && in_array((int) ($current->errorInfo[1] ?? 0), [1062, 1451, 1452], true)) {
                return true;
            }
        }
        return false;
    }

    public static function reset(): void
    {
        self::$instance = null;
    }

    private static function applyTimezone(PDO $pdo): void
    {
        $timezoneName = (string) config('app.timezone', 'UTC');

        try {
            $tz = new DateTimeZone($timezoneName);
            $now = new DateTimeImmutable('now', $tz);
            $offsetSeconds = $tz->getOffset($now);
            $sign = $offsetSeconds >= 0 ? '+' : '-';
            $absolute = abs($offsetSeconds);
            $hours = intdiv($absolute, 3600);
            $minutes = intdiv($absolute % 3600, 60);
            $mysqlOffset = sprintf('%s%02d:%02d', $sign, $hours, $minutes);

            $statement = $pdo->prepare('SET time_zone = :offset');
            $statement->execute(['offset' => $mysqlOffset]);
        } catch (Throwable $exception) {
            error_log('[Database::applyTimezone] ' . $exception->getMessage());
        }
    }
}
