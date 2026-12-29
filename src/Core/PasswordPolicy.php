<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Règles et hachage des mots de passe (ENF-01).
 */
final class PasswordPolicy
{
    public const MIN_LENGTH = 10;
    /** bcrypt ignore tout ce qui dépasse 72 octets. */
    public const MAX_BYTES = 72;
    /** Un mot de passe temporaire non utilisé cesse de fonctionner après ce délai. */
    public const TEMPORARY_HOURS = 72;

    private const OPTIONS = ['cost' => 12];

    /** Empreinte sans titulaire, de même coût que les vraies : le temps de réponse ne révèle pas un compte. */
    private const DUMMY_HASH = '$2y$12$43L/372qzunV8bUTX/Drbe.KwDUUe0DLJhLt1wgdq8j1X6JCMLhJi';

    /** Mots trop courants, même suivis de chiffres ou de signes. */
    private const COMMON_WORDS = [
        'password', 'passwords', 'motdepasse', 'monmotdepasse', 'azerty', 'azertyuiop', 'qwerty', 'qwertyuiop',
        'admin', 'administrateur', 'administrator', 'root', 'utilisateur', 'bonjour', 'bienvenue', 'welcome',
        'soleil', 'football', 'iloveyou', 'jetaime', 'letmein', 'changeme', 'changezmoi', 'secret', 'monsecret',
        'princesse', 'doudou', 'chouchou', 'loulou', 'cameroun', 'douala', 'yaounde', 'ecole', 'etablissement',
        'formation', 'directeur', 'directrice', 'professeur', 'etabdemo', 'test', 'demo', 'dragon', 'monkey',
    ];

    private const SEQUENCES = [
        '012345678901234567890', 'abcdefghijklmnopqrstuvwxyz', 'azertyuiopqsdfghjklmwxcvbn',
        'qwertyuiopasdfghjklzxcvbnm',
    ];

    public static function hash(string $password): string
    {
        return password_hash($password, PASSWORD_BCRYPT, self::OPTIONS);
    }

    public static function needsRehash(string $hash): bool
    {
        return password_needs_rehash($hash, PASSWORD_BCRYPT, self::OPTIONS);
    }

    /** Fait le même travail qu'une vraie vérification, pour un compte inconnu ou bloqué. */
    public static function simulateCheck(string $password): void
    {
        password_verify($password, self::DUMMY_HASH);
    }

    /** Date limite d'un mot de passe temporaire défini maintenant. */
    public static function temporaryExpiry(?int $now = null): string
    {
        return date('Y-m-d H:i:s', ($now ?? time()) + self::TEMPORARY_HOURS * 3600);
    }

    /**
     * Indique si le mot de passe temporaire d'un compte a dépassé sa date limite.
     *
     * @param array<string, mixed> $user
     */
    public static function isTemporaryExpired(array $user, ?int $now = null): bool
    {
        $expiry = $user['temp_password_expires_at'] ?? null;

        return !empty($user['must_change_password'])
            && $expiry !== null
            && (int) strtotime((string) $expiry) <= ($now ?? time());
    }

    /**
     * Retourne la première raison de refus, ou null si le mot de passe est acceptable.
     */
    public static function refusal(string $password, string $username = '', string $email = ''): ?string
    {
        if (mb_strlen($password, 'UTF-8') < self::MIN_LENGTH) {
            return sprintf('Le mot de passe doit contenir au moins %d caractères.', self::MIN_LENGTH);
        }
        if (strlen($password) > self::MAX_BYTES) {
            return sprintf('Le mot de passe est trop long : %d caractères au maximum, une lettre accentuée comptant double.', self::MAX_BYTES);
        }
        if (preg_match('/[\x00-\x1F\x7F]/', $password) === 1) {
            return 'Le mot de passe contient un caractère non autorisé.';
        }

        $lower = mb_strtolower($password, 'UTF-8');
        $compact = (string) preg_replace('/[^a-z0-9]/', '', $lower);
        $word = (string) preg_replace('/[^a-z]/', '', strtr($lower, ['@' => 'a', '0' => 'o', '1' => 'i', '3' => 'e', '$' => 's', '5' => 's']));
        $letters = (string) preg_replace('/[^a-z]/', '', $lower);

        $isCommon = count(array_unique(mb_str_split($lower, 1, 'UTF-8'))) < 5
            || preg_match('/\p{L}/u', $lower) !== 1
            || in_array($letters, self::COMMON_WORDS, true)
            || in_array(rtrim($word, 'ioes'), array_map(static fn (string $item): string => rtrim($item, 'ioes'), self::COMMON_WORDS), true);
        foreach (self::SEQUENCES as $sequence) {
            $isCommon = $isCommon || ($compact !== '' && (str_contains($sequence, $compact) || str_contains(strrev($sequence), $compact)));
        }
        if ($isCommon) {
            return 'Ce mot de passe est trop courant ou trop prévisible. Choisissez par exemple plusieurs mots sans lien entre eux.';
        }

        foreach ([$username, explode('@', $email)[0]] as $personal) {
            $personal = (string) preg_replace('/[^a-z0-9]/', '', mb_strtolower($personal, 'UTF-8'));
            if (strlen($personal) >= 4 && str_contains($compact, $personal)) {
                return 'Le mot de passe ne doit pas contenir le nom d’utilisateur ni l’adresse e-mail.';
            }
        }

        return null;
    }
}
