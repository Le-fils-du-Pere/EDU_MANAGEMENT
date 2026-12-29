<?php

declare(strict_types=1);

/**
 * Chargement de la configuration et du fichier .env local.
 * Aucune bibliothèque externe : lecture directe et sécurisée.
 */

if (!function_exists('load_dotenv')) {
    function load_dotenv(string $filePath): void
    {
        if (!is_file($filePath) || !is_readable($filePath)) {
            return;
        }

        $lines = file($filePath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if ($lines === false) {
            return;
        }

        foreach ($lines as $rawLine) {
            $line = trim($rawLine);
            if ($line === '' || str_starts_with($line, '#')) {
                continue;
            }

            $separatorPos = strpos($line, '=');
            if ($separatorPos === false) {
                continue;
            }

            $name = trim(substr($line, 0, $separatorPos));
            $value = trim(substr($line, $separatorPos + 1));

            if ($name === '' || !preg_match('/^[A-Z0-9_]+$/i', $name)) {
                continue;
            }

            // Ne pas écraser une variable déjà fournie par l'hébergeur (ex. Railway)
            if (array_key_exists($name, $_ENV) || getenv($name) !== false) {
                continue;
            }

            $length = strlen($value);
            if (
                $length >= 2 &&
                (($value[0] === '"' && $value[$length - 1] === '"') ||
                 ($value[0] === "'" && $value[$length - 1] === "'"))
            ) {
                $value = substr($value, 1, -1);
            }

            $_ENV[$name] = $value;
            $_SERVER[$name] = $value;
            putenv($name . '=' . $value);
        }
    }
}

$rootDir = dirname(__DIR__, 2);
load_dotenv($rootDir . '/.env');

if (!function_exists('env_value')) {
    function env_value(string $key, string $default = ''): string
    {
        $value = $_ENV[$key] ?? $_SERVER[$key] ?? getenv($key);
        if ($value === false || $value === null) {
            return $default;
        }

        return (string) $value;
    }
}

// Seule la valeur « local » allège les protections. Une valeur absente, inconnue ou mal écrite
// (« prod », « Production »…) vaut production : aucune erreur détaillée, cookie Secure, HSTS.
$appEnv = strtolower(trim(env_value('APP_ENV', 'production'))) === 'local' ? 'local' : 'production';
$appTimezone = env_value('APP_TIMEZONE', 'Africa/Douala');

try {
    new DateTimeZone($appTimezone);
} catch (Throwable) {
    $appTimezone = 'UTC';
}

date_default_timezone_set($appTimezone);

if ($appEnv === 'production') {
    ini_set('display_errors', '0');
    ini_set('display_startup_errors', '0');
    error_reporting(E_ALL);
    ini_set('log_errors', '1');
} else {
    ini_set('display_errors', '1');
    ini_set('display_startup_errors', '1');
    error_reporting(E_ALL);
}

$config = [
    'app' => [
        'name' => env_value('APP_NAME', 'Gestion d’établissement'),
        'env' => $appEnv,
        'timezone' => $appTimezone,
        'root_dir' => $rootDir,
        // À activer uniquement derrière un proxy de confiance (Railway) qui écrit X-Real-IP.
        'trust_proxy' => env_value('TRUST_PROXY', '0') === '1',
        'session_lifetime' => 1800, // 30 minutes d'inactivité (EF-03)
    ],
    'db' => [
        'host' => env_value('DB_HOST', '127.0.0.1'),
        'port' => env_value('DB_PORT', '3306'),
        'name' => env_value('DB_NAME', 'gestion'),
        'user' => env_value('DB_USER', ''),
        'password' => env_value('DB_PASSWORD', ''),
        'charset' => 'utf8mb4',
    ],
];

if (!function_exists('config')) {
    /**
     * Accède à une clé de configuration en notation pointée (ex. 'db.host').
     */
    function config(string $key, mixed $default = null): mixed
    {
        global $config;

        $segments = explode('.', $key);
        $current = $config;

        foreach ($segments as $segment) {
            if (!is_array($current) || !array_key_exists($segment, $current)) {
                return $default;
            }
            $current = $current[$segment];
        }

        return $current;
    }
}

return $config;
