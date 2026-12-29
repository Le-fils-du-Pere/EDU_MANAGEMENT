<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Protection anti-CSRF (ENF-03) : un jeton aléatoire par session,
 * vérifié en temps constant sur chaque requête POST.
 */
final class Csrf
{
    private const SESSION_KEY = '_csrf_token';

    /**
     * Retourne le jeton CSRF courant ou en génère un nouveau.
     */
    public static function token(): string
    {
        start_secure_session();

        $existing = $_SESSION[self::SESSION_KEY] ?? null;
        if (!is_string($existing) || strlen($existing) < 32) {
            $existing = bin2hex(random_bytes(32));
            $_SESSION[self::SESSION_KEY] = $existing;
        }

        return $existing;
    }

    /**
     * Génère le champ HTML caché prêt à insérer dans un formulaire POST.
     */
    public static function field(): string
    {
        return '<input type="hidden" name="csrf_token" value="' . e(self::token()) . '">';
    }

    /**
     * Vérifie la validité du jeton transmis (temps constant).
     */
    public static function verify(?string $submitted): bool
    {
        if (!is_string($submitted) || $submitted === '') {
            return false;
        }

        $expected = $_SESSION[self::SESSION_KEY] ?? null;
        if (!is_string($expected) || $expected === '') {
            return false;
        }

        return hash_equals($expected, $submitted);
    }

    /**
     * Bloque la requête en HTTP 403 si le jeton POST est absent ou invalide.
     */
    public static function requireValid(): void
    {
        $submitted = isset($_POST['csrf_token']) ? (string) $_POST['csrf_token'] : null;
        if (self::verify($submitted)) {
            return;
        }

        $user = Auth::user();
        http_response_code(403);
        echo View::render(
            'errors/403',
            [
                'title' => 'Requête refusée',
                'message' => 'Le jeton de sécurité du formulaire est absent ou expiré. Rechargez la page puis réessayez.',
                'user' => $user !== null ? Auth::viewUser($user) : null,
                'csrfToken' => self::token(),
            ],
            $user !== null ? 'layout' : null
        );
        exit;
    }

    /**
     * Régénère le jeton après connexion ou déconnexion.
     */
    public static function regenerate(): string
    {
        start_secure_session();
        $token = bin2hex(random_bytes(32));
        $_SESSION[self::SESSION_KEY] = $token;
        return $token;
    }
}
