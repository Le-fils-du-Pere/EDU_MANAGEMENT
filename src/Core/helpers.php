<?php

declare(strict_types=1);

/**
 * Fonctions utilitaires globales : échappement HTML, redirections,
 * messages flash, session sécurisée et réponses JSON.
 */

if (!function_exists('e')) {
    /**
     * Échappe une valeur pour affichage HTML sûr (prévention XSS).
     */
    function e(mixed $value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}

if (!function_exists('start_secure_session')) {
    /**
     * Démarre la session PHP avec les options de sécurité ENF-04.
     */
    function start_secure_session(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }

        $isProduction = (string) config('app.env', 'production') === 'production';
        $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (config('app.trust_proxy') === true && ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');

        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        // La valeur PHP par défaut (24 min) supprimerait la session avant les 30 min d'EF-03.
        ini_set('session.gc_maxlifetime', (string) ((int) config('app.session_lifetime', 1800) + 300));

        session_set_cookie_params([
            'lifetime' => 0,
            'path' => '/',
            'domain' => '',
            'secure' => $isProduction || $isHttps,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);

        session_name('GESTION_ETAB_SID');
        session_start();
    }
}

if (!function_exists('redirect')) {
    /**
     * Redirige vers une route interne (pattern Post/Redirect/Get).
     */
    function redirect(string $path, int $statusCode = 302): never
    {
        $target = str_starts_with($path, '/') ? $path : '/' . $path;
        // Neutralise toute tentative de redirection ouverte (//evil.com)
        if (str_starts_with($target, '//')) {
            $target = '/';
        }

        header('Location: ' . $target, true, $statusCode);
        exit;
    }
}

if (!function_exists('flash_set')) {
    /**
     * Enregistre un message flash dans la session ('success', 'error', 'info').
     */
    function flash_set(string $type, string $message): void
    {
        start_secure_session();
        if (!isset($_SESSION['_flash']) || !is_array($_SESSION['_flash'])) {
            $_SESSION['_flash'] = [];
        }

        $_SESSION['_flash'][] = [
            'type' => $type,
            'message' => $message,
        ];
    }
}

if (!function_exists('flash_get')) {
    /**
     * Lit et vide les messages flash en attente.
     *
     * @return list<array{type: string, message: string}>
     */
    function flash_get(): array
    {
        start_secure_session();
        $messages = $_SESSION['_flash'] ?? [];
        unset($_SESSION['_flash']);

        return is_array($messages) ? array_values($messages) : [];
    }
}

if (!function_exists('is_iso_date')) {
    /**
     * Vérifie le format AAAA-MM-JJ et l'existence de la date dans le calendrier.
     */
    function is_iso_date(string $date): bool
    {
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $date, $m)) {
            return false;
        }

        return checkdate((int) $m[2], (int) $m[3], (int) $m[1]);
    }
}

if (!function_exists('bar_percent')) {
    /**
     * Largeur d'une barre CSS, entre 0 et 100, sans division par zéro.
     */
    function bar_percent(int $value, int $max): int
    {
        return $max <= 0 ? 0 : max(0, min(100, (int) round($value * 100 / $max)));
    }
}

if (!function_exists('is_post')) {
    function is_post(): bool
    {
        return strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'POST';
    }
}

if (!function_exists('json_response')) {
    /**
     * Envoie une réponse JSON UTF-8 propre et interrompt l'exécution.
     *
     * @param array<string, mixed> $payload
     */
    function json_response(array $payload, int $statusCode = 200): never
    {
        http_response_code($statusCode);
        header('Content-Type: application/json; charset=UTF-8');
        header('Cache-Control: no-store, no-cache, must-revalidate');

        echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
        exit;
    }
}

if (!function_exists('public_error')) {
    /**
     * Message affichable d'un refus métier ; le texte d'une erreur SQL n'est jamais montré.
     */
    function public_error(Throwable $exception): string
    {
        if ($exception instanceof PDOException) {
            error_log('[Operation] ' . $exception->getMessage());
            return 'L’opération n’a pas pu être enregistrée. Rien n’a été modifié. Réessayez.';
        }

        return $exception->getMessage();
    }
}

if (!function_exists('is_valid_input')) {
    /**
     * Contrôle les paramètres reçus : texte UTF-8 sans octet nul, et aucune liste
     * sauf pour les noms autorisés (lignes de champs simples, ex. entries[4][status]).
     *
     * @param array<int|string, mixed> $input
     * @param list<string> $arrayNames
     */
    function is_valid_input(array $input, array $arrayNames = [], int $depth = 0): bool
    {
        foreach ($input as $name => $value) {
            if (!mb_check_encoding((string) $name, 'UTF-8') || str_contains((string) $name, "\0")) {
                return false;
            }
            if (is_array($value)) {
                $allowed = $depth === 0 ? in_array($name, $arrayNames, true) : $depth === 1;
                if (!$allowed || !is_valid_input($value, $arrayNames, $depth + 1)) {
                    return false;
                }
            } elseif (!mb_check_encoding((string) $value, 'UTF-8') || str_contains((string) $value, "\0")) {
                return false;
            }
        }

        return true;
    }
}

if (!function_exists('csv_safe')) {
    /**
     * Neutralise une cellule CSV contre l'injection de formules (=, +, -, @).
     */
    function csv_safe(mixed $value): string
    {
        $text = (string) $value;
        if ($text !== '' && in_array($text[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'" . $text;
        }

        return $text;
    }
}
