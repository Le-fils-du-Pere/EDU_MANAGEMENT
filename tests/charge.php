<?php

declare(strict_types=1);

/**
 * Essai de charge (ENF-06) : 50 sessions demandent la même page en même temps.
 * Usage : php tests/charge.php http://localhost:8000 form.demo [sessions]
 * Le mot de passe est demandé, ou lu dans la variable d'environnement CHARGE_PASSWORD.
 *
 * À lancer sur un serveur de test avec les données fictives, jamais pendant l'utilisation réelle.
 * Le serveur intégré de PHP traite une demande à la fois : utilisez Apache ou FrankenPHP.
 */

if (PHP_SAPI !== 'cli' || !extension_loaded('curl')) {
    fwrite(STDERR, "Ce script s'exécute en ligne de commande, avec l'extension curl.\n");
    exit(1);
}

$baseUrl = rtrim((string) ($argv[1] ?? ''), '/');
$identifier = (string) ($argv[2] ?? '');
$sessions = max(1, min(200, (int) ($argv[3] ?? 50)));
$limitSeconds = 3.0;
if (filter_var($baseUrl, FILTER_VALIDATE_URL) === false || $identifier === '') {
    fwrite(STDERR, "Usage : php tests/charge.php ADRESSE IDENTIFIANT [SESSIONS]\n");
    exit(1);
}

$password = (string) getenv('CHARGE_PASSWORD');
if ($password === '') {
    fwrite(STDOUT, 'Mot de passe : ');
    $password = rtrim((string) fgets(STDIN), "\r\n");
}

/** @return CurlHandle */
function client(): CurlHandle
{
    $handle = curl_init();
    curl_setopt_array($handle, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEFILE => '', CURLOPT_TIMEOUT => 60]);
    return $handle;
}

$clients = [];
for ($i = 0; $i < $sessions; $i++) {
    $handle = client();
    curl_setopt($handle, CURLOPT_URL, $baseUrl . '/login');
    $page = (string) curl_exec($handle);
    if (preg_match('/name="csrf_token" value="([0-9a-f]+)"/', $page, $match) !== 1) {
        fwrite(STDERR, "Page de connexion introuvable à cette adresse.\n");
        exit(1);
    }
    curl_setopt_array($handle, [
        CURLOPT_POSTFIELDS => http_build_query(['identifier' => $identifier, 'password' => $password, 'csrf_token' => $match[1]]),
    ]);
    curl_exec($handle);
    if (curl_getinfo($handle, CURLINFO_RESPONSE_CODE) !== 302) {
        fwrite(STDERR, "Connexion refusée : vérifiez l'identifiant et le mot de passe.\n");
        exit(1);
    }
    curl_setopt($handle, CURLOPT_HTTPGET, true);
    $clients[] = $handle;
}
echo sprintf("%d sessions ouvertes. Limite : %.0f s par page.\n", $sessions, $limitSeconds);

$success = true;
foreach (['/', '/tasks', '/timetables', '/lesson-plans', '/notifications'] as $path) {
    $multi = curl_multi_init();
    foreach ($clients as $handle) {
        curl_setopt($handle, CURLOPT_URL, $baseUrl . $path);
        curl_multi_add_handle($multi, $handle);
    }
    do {
        $status = curl_multi_exec($multi, $running);
        if ($running > 0) {
            curl_multi_select($multi, 0.1);
        }
    } while ($running > 0 && $status === CURLM_OK);

    $times = [];
    $errors = 0;
    foreach ($clients as $handle) {
        $times[] = (float) curl_getinfo($handle, CURLINFO_TOTAL_TIME);
        $errors += curl_getinfo($handle, CURLINFO_RESPONSE_CODE) === 200 ? 0 : 1;
        curl_multi_remove_handle($multi, $handle);
    }
    sort($times);
    $slowest = (float) end($times);
    $isValid = $errors === 0 && $slowest < $limitSeconds;
    $success = $success && $isValid;
    echo sprintf(
        "%-16s médiane %.2f s, la plus lente %.2f s, erreurs %d : %s\n",
        $path,
        $times[intdiv(count($times), 2)],
        $slowest,
        $errors,
        $isValid ? 'conforme' : 'NON CONFORME'
    );
}

exit($success ? 0 : 1);
