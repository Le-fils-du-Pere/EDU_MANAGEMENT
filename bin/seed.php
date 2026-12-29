<?php

declare(strict_types=1);

/**
 * Charge les données fictives de database/seed.sql, en local uniquement.
 * Usage : php bin/seed.php
 *
 * Refuse si APP_ENV n'est pas « local » ou si la base contient un compte réel :
 * ces données créent un administrateur dont le mot de passe est public.
 */

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "Ce script doit être exécuté en ligne de commande (CLI).\n");
    exit(1);
}

use App\Core\Database;

$rootDir = dirname(__DIR__);
require_once $rootDir . '/src/Core/config.php';
require_once $rootDir . '/src/Core/Database.php';
require_once $rootDir . '/src/Core/sql_script.php';

try {
    if (config('app.env') !== 'local') {
        throw new RuntimeException('données de démonstration refusées : APP_ENV doit valoir « local ».');
    }

    $pdo = Database::connection();
    $realAccounts = (int) $pdo->query("SELECT COUNT(*) FROM users WHERE email NOT LIKE '%@horizon-demo.local'")->fetchColumn();
    if ($realAccounts > 0) {
        throw new RuntimeException(sprintf('données de démonstration refusées : la base contient %d compte(s) réel(s).', $realAccounts));
    }

    $sql = file_get_contents($rootDir . '/database/seed.sql');
    if ($sql === false) {
        throw new RuntimeException('impossible de lire database/seed.sql.');
    }

    $pdo->beginTransaction();
    $pdo->exec('SET @donnees_demo_locales = 1');
    foreach (splitSqlStatements($sql) as $statement) {
        $pdo->exec($statement);
    }
    $pdo->commit();

    echo "[OK]     Données de démonstration chargées.\n";
    exit(0);
} catch (Throwable $exception) {
    fwrite(STDERR, '[ERREUR] ' . $exception->getMessage() . "\n");
    exit(1);
}
