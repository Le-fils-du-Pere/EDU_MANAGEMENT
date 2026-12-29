<?php

declare(strict_types=1);

/**
 * Script CLI de migration idempotente et d'amorçage du premier administrateur.
 * Usage : php bin/migrate.php
 *
 * Comportement :
 * 1. Crée la table schema_migrations si absente.
 * 2. Applique database/schema.sql une seule fois.
 * 3. Applique database/migrations/*.sql (tri alphabétique) une seule fois chacun.
 * 4. Crée le premier compte ADMIN depuis ADMIN_USERNAME et ADMIN_PASSWORD
 *    uniquement si la table users est vide.
 */

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "Ce script doit être exécuté en ligne de commande (CLI).\n");
    exit(1);
}

use App\Core\Database;
use App\Core\PasswordPolicy;

$rootDir = dirname(__DIR__);
require_once $rootDir . '/src/Core/config.php';
require_once $rootDir . '/src/Core/Database.php';
require_once $rootDir . '/src/Core/PasswordPolicy.php';
require_once $rootDir . '/src/Core/sql_script.php';

function applySqlFile(PDO $pdo, string $migrationKey, string $filePath): bool
{
    $checkStmt = $pdo->prepare('SELECT 1 FROM schema_migrations WHERE filename = :filename LIMIT 1');
    $checkStmt->execute(['filename' => $migrationKey]);
    if ($checkStmt->fetchColumn() !== false) {
        echo sprintf("[IGNORE] Déjà appliquée : %s\n", $migrationKey);
        return false;
    }

    $sql = file_get_contents($filePath);
    if ($sql === false) {
        throw new RuntimeException('Impossible de lire le fichier SQL : ' . $filePath);
    }

    $statements = splitSqlStatements($sql);
    echo sprintf("[APPLY]  %s (%d instructions)\n", $migrationKey, count($statements));

    foreach ($statements as $statement) {
        $pdo->exec($statement);
    }

    $insertStmt = $pdo->prepare('INSERT INTO schema_migrations (filename) VALUES (:filename)');
    $insertStmt->execute(['filename' => $migrationKey]);

    echo sprintf("[OK]     Migration enregistrée : %s\n", $migrationKey);
    return true;
}

function ensureInitialAdmin(PDO $pdo): void
{
    $countStmt = $pdo->query('SELECT COUNT(*) FROM users');
    $userCount = (int) ($countStmt !== false ? $countStmt->fetchColumn() : 0);

    if ($userCount > 0) {
        echo sprintf("[SKIP]   Table users non vide (%d compte(s)) : création admin ignorée.\n", $userCount);
        return;
    }

    $adminUsername = trim(env_value('ADMIN_USERNAME', ''));
    $adminPassword = env_value('ADMIN_PASSWORD', '');
    $adminEmail = trim(env_value('ADMIN_EMAIL', ''));

    if ($adminUsername === '' || $adminPassword === '') {
        echo "[INFO]   Aucun compte existant. Définissez ADMIN_USERNAME et ADMIN_PASSWORD pour créer le premier administrateur.\n";
        return;
    }

    $refusal = PasswordPolicy::refusal($adminPassword, $adminUsername, $adminEmail);
    if ($refusal !== null) {
        throw new RuntimeException('ADMIN_PASSWORD refusé (ENF-01). ' . $refusal);
    }

    if ($adminEmail === '') {
        $adminEmail = str_contains($adminUsername, '@')
            ? $adminUsername
            : $adminUsername . '@etablissement.local';
    }

    $passwordHash = PasswordPolicy::hash($adminPassword);

    $pdo->beginTransaction();
    try {
        $insertUser = $pdo->prepare(
            'INSERT INTO users (staff_id, username, email, password_hash, role, is_coordinator, status, must_change_password)
             VALUES (NULL, :username, :email, :password_hash, :role, 0, :status, 1)'
        );
        $insertUser->execute([
            'username' => $adminUsername,
            'email' => $adminEmail,
            'password_hash' => $passwordHash,
            'role' => 'ADMIN',
            'status' => 'actif',
        ]);

        $newUserId = (int) $pdo->lastInsertId();

        $insertLog = $pdo->prepare(
            'INSERT INTO audit_log (user_id, action, entity, entity_id, details, ip)
             VALUES (:user_id, :action, :entity, :entity_id, :details, :ip)'
        );
        $insertLog->execute([
            'user_id' => $newUserId,
            'action' => 'INIT_ADMIN',
            'entity' => 'users',
            'entity_id' => $newUserId,
            'details' => 'Création initiale du premier compte administrateur via bin/migrate.php.',
            'ip' => '127.0.0.1',
        ]);

        $pdo->commit();
        echo sprintf("[OK]     Premier compte administrateur créé : %s (changement de mot de passe requis).\n", $adminUsername);
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $exception;
    }
}

try {
    $pdo = Database::connection();

    // 1. Créer la table de suivi des migrations si elle n'existe pas
    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS schema_migrations (
            filename VARCHAR(255) NOT NULL,
            applied_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (filename)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );

    // 2. Appliquer le schéma principal une seule fois
    $schemaPath = $rootDir . '/database/schema.sql';
    if (!is_file($schemaPath)) {
        throw new RuntimeException('Fichier introuvable : database/schema.sql');
    }
    applySqlFile($pdo, 'schema.sql', $schemaPath);

    // 3. Appliquer les migrations incrémentales dans l'ordre alphabétique
    $migrationsDir = $rootDir . '/database/migrations';
    if (is_dir($migrationsDir)) {
        $files = glob($migrationsDir . '/*.sql') ?: [];
        sort($files, SORT_STRING);

        foreach ($files as $filePath) {
            $key = 'migrations/' . basename($filePath);
            applySqlFile($pdo, $key, $filePath);
        }
    }

    // 4. Créer le premier administrateur si users est vide
    ensureInitialAdmin($pdo);

    echo "[DONE]   Migrations terminées sans erreur.\n";
    exit(0);
} catch (Throwable $exception) {
    fwrite(STDERR, '[ERREUR] ' . $exception->getMessage() . "\n");
    exit(1);
}
