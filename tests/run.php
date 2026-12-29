<?php

declare(strict_types=1);

/**
 * Lanceur de tests minimaliste en PHP pur (aucune bibliothèque externe).
 * Exécution : php tests/run.php
 */

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "Ce script doit être exécuté en ligne de commande (CLI).\n");
    exit(1);
}

$rootDir = dirname(__DIR__);
require_once $rootDir . '/src/Core/config.php';
require_once $rootDir . '/src/Core/helpers.php';
require_once $rootDir . '/src/Core/View.php';
require_once $rootDir . '/src/Core/Router.php';

use App\Core\View;

$passed = 0;
$failed = 0;

function runTest(string $name, callable $callback): void
{
    global $passed, $failed;

    try {
        $callback();
        $passed++;
        echo "[PASS] {$name}\n";
    } catch (Throwable $exception) {
        $failed++;
        fwrite(STDERR, "[FAIL] {$name} : {$exception->getMessage()}\n");
    }
}

function assertTrue(bool $condition, string $message = 'Condition attendue à true.'): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function assertSame(mixed $expected, mixed $actual, string $message = ''): void
{
    if ($expected !== $actual) {
        $prefix = $message !== '' ? $message . ' — ' : '';
        throw new RuntimeException(
            sprintf('%sAttendu : %s, obtenu : %s', $prefix, var_export($expected, true), var_export($actual, true))
        );
    }
}

// -----------------------------------------------------------------------------
// 1. Utilitaires de sécurité (helpers.php)
// -----------------------------------------------------------------------------
runTest('e() échappe les balises HTML et guillemets', static function (): void {
    $input = '<script>alert("xss")</script> & \'test\'';
    $escaped = e($input);
    assertSame('&lt;script&gt;alert(&quot;xss&quot;)&lt;/script&gt; &amp; &#039;test&#039;', $escaped);
});

runTest('csv_safe() neutralise les formules de tableur', static function (): void {
    assertSame("'=SUM(A1:A2)", csv_safe('=SUM(A1:A2)'));
    assertSame("'+cmd", csv_safe('+cmd'));
    assertSame("'-1+1", csv_safe('-1+1'));
    assertSame("'@import", csv_safe('@import'));
    assertSame('Normal', csv_safe('Normal'));
    assertSame('', csv_safe(''));
});

runTest('config() lit la configuration pointée et retourne la valeur par défaut', static function (): void {
    assertSame('utf8mb4', config('db.charset'));
    assertSame('fallback', config('inexistant.cle', 'fallback'));
    assertSame(1800, config('app.session_lifetime'));
});

// -----------------------------------------------------------------------------
// 2. Sécurité du moteur de vues (View.php)
// -----------------------------------------------------------------------------
runTest('View::render() bloque toute traversée de chemin', static function (): void {
    $blocked = false;
    try {
        View::render('../src/Core/config');
    } catch (RuntimeException) {
        $blocked = true;
    }
    assertTrue($blocked, 'View::render() doit refuser "../".');
});

// Fourni aux vues pour que les tests n'utilisent pas la base.
$testInstitution = ['name' => 'École <Test>', 'address' => 'Rue 1', 'phone' => '', 'email' => 'e@x.fr'];
require_once $rootDir . '/src/Models/Setting.php';

runTest('View::render() génère le gabarit du tableau de bord sans erreur', static function () use ($rootDir, $testInstitution): void {
    assertTrue(is_file($rootDir . '/views/layout.php'), 'views/layout.php manquant.');
    $html = View::render(
        'dashboard/teaching',
        ['user' => ['name' => 'Test'], 
            'title' => 'Test Établissement',
            'staffId' => 0,
            'institution' => $testInstitution,
            'flashes' => [],
            'currentPath' => '/',
        ],
        'layout'
    );
    assertTrue(str_contains($html, 'Test Établissement'), 'Titre absent du rendu.');
    assertTrue(str_contains($html, 'École &lt;Test&gt; · Rue 1 · e@x.fr'), 'Nom et coordonnées absents du pied de page (EF-33).');
    assertTrue(str_contains($html, 'nav-toggle'), 'Case à cocher menu mobile absente.');
    assertTrue(!str_contains($html, '<script'), 'Aucun script JS ne doit apparaître dans le gabarit.');
});

// -----------------------------------------------------------------------------
// 3. Schéma SQL (Prompt 2)
// -----------------------------------------------------------------------------
runTest('database/schema.sql contient les 14 tables métier + schema_migrations', static function () use ($rootDir): void {
    $sql = file_get_contents($rootDir . '/database/schema.sql');
    assertTrue($sql !== false, 'database/schema.sql illisible.');

    $expectedTables = [
        'departments',
        'staff',
        'users',
        'attendance',
        'leave_requests',
        'tasks',
        'task_updates',
        'subjects',
        'teaching_assignments',
        'timetables',
        'lesson_plans',
        'notifications',
        'audit_log',
        'settings',
        'schema_migrations',
    ];

    foreach ($expectedTables as $table) {
        assertTrue(
            str_contains($sql, 'CREATE TABLE IF NOT EXISTS ' . $table . ' '),
            'Table manquante : ' . $table
        );
    }

    assertTrue(str_contains($sql, 'ENGINE=InnoDB'), 'Moteur InnoDB requis.');
    assertTrue(str_contains($sql, 'utf8mb4_unicode_ci'), 'Collation utf8mb4_unicode_ci requise.');
    assertTrue(str_contains($sql, 'ON DELETE RESTRICT'), 'Contraintes ON DELETE RESTRICT requises.');
});

// -----------------------------------------------------------------------------
// 4. Feuille de style (Prompt 3)
// -----------------------------------------------------------------------------
runTest('public/assets/css/style.css respecte la palette et les règles sans JS', static function () use ($rootDir): void {
    $css = file_get_contents($rootDir . '/public/assets/css/style.css');
    assertTrue($css !== false, 'style.css illisible.');

    foreach (['#13294B', '#2F6DB5', '#1F8A8A', '#E5A93D'] as $color) {
        assertTrue(str_contains($css, $color), 'Couleur manquante : ' . $color);
    }

    assertTrue(str_contains($css, '.nav-toggle-input:checked ~ .sidebar'), 'Menu checkbox CSS absent.');
    assertTrue(str_contains($css, '@media (min-width: 900px)'), 'Point de rupture 900 px absent.');
    assertTrue(str_contains($css, '@media print'), 'Feuille d’impression absente.');
});

// -----------------------------------------------------------------------------
// 5. Hygiène dépôt et secrets (Prompt 4)
// -----------------------------------------------------------------------------
runTest('.gitignore protège le fichier .env et les sauvegardes locales', static function () use ($rootDir): void {
    $gitignore = file_get_contents($rootDir . '/.gitignore');
    assertTrue($gitignore !== false, '.gitignore manquant.');
    assertTrue(str_contains($gitignore, '.env'), '.env doit être ignoré par Git.');
    // Un .env local est normal en développement ; la CI vérifie qu'il n'est pas versionné.
    assertTrue(preg_match('/^\.env$/m', str_replace("\r", '', $gitignore)) === 1, 'La ligne .env doit figurer dans .gitignore.');
});

// -----------------------------------------------------------------------------
// 6. Authentification, CSRF et matrice RBAC (Prompt 5)
// -----------------------------------------------------------------------------
require_once $rootDir . '/src/Core/Csrf.php';
require_once $rootDir . '/src/Models/AuditLog.php';
require_once $rootDir . '/src/Models/LoginThrottle.php';
require_once $rootDir . '/src/Models/User.php';
require_once $rootDir . '/src/Models/Notification.php';
require_once $rootDir . '/src/Core/PasswordPolicy.php';
require_once $rootDir . '/src/Core/Auth.php';

runTest('PasswordPolicy::refusal() applique ENF-01', static function (): void {
    $refused = ['court9', '123456789', '1234567890', '2026-12-29-00', 'aaaaaaaaaaaa', 'MotDePasse1!', 'P@ssw0rd2026', 'azertyuiop', 'Azerty12345',
        'abcdefghij', 'Bienvenue2026!', 'EtabDemo2026!', str_repeat('Abcd1-', 12) . 'x', "abcdefg\0hijklmn", 'xForm.Demo-99', 'pauline.NDONGO1'];
    foreach ($refused as $password) {
        assertTrue(\App\Core\PasswordPolicy::refusal($password, 'form.demo', 'pauline.ndongo@x.local') !== null, 'Doit être refusé : ' . $password);
    }
    foreach (['tulipe-camion-vert', 'Temporaire1!', 'kX9#mQ2$vL', str_repeat('Abcd1-', 12), 'éléphant bleu ciel'] as $password) {
        assertSame(null, \App\Core\PasswordPolicy::refusal($password, 'form.demo', 'pauline.ndongo@x.local'), $password);
    }
});

runTest('PasswordPolicy : mot de passe temporaire valable 72 heures', static function (): void {
    $now = 1_700_000_000;
    $user = ['must_change_password' => 1, 'temp_password_expires_at' => \App\Core\PasswordPolicy::temporaryExpiry($now)];
    assertTrue(!\App\Core\PasswordPolicy::isTemporaryExpired($user, $now + 72 * 3600 - 1));
    assertTrue(\App\Core\PasswordPolicy::isTemporaryExpired($user, $now + 72 * 3600));
    assertTrue(!\App\Core\PasswordPolicy::isTemporaryExpired(['must_change_password' => 1, 'temp_password_expires_at' => null], $now));
    assertTrue(!\App\Core\PasswordPolicy::isTemporaryExpired(['must_change_password' => 0] + $user, $now + 999999));
});

runTest('Auth::isSessionTooOld() limite une session à 12 heures', static function (): void {
    $now = 1_700_000_000;
    assertTrue(!\App\Core\Auth::isSessionTooOld($now - 43199, $now));
    assertTrue(\App\Core\Auth::isSessionTooOld($now - 43200, $now));
    assertTrue(\App\Core\Auth::isSessionTooOld(null, $now), 'Session sans date de début.');
});

runTest('is_valid_input() refuse encodage invalide, octet nul et listes inattendues', static function (): void {
    assertTrue(is_valid_input(['q' => 'Élodie', 'entries' => [4 => ['status' => 'present', 'note' => '']]], ['entries']));
    foreach ([['q' => "a\xFF"], ['q' => "a\0b"], ["q\xFF" => 'a'], ['q' => ['x']], ['entries' => [4 => ['status' => ['x']]]], ['entries' => [4 => ['note' => "\xFF"]]]] as $input) {
        assertTrue(!is_valid_input($input, ['entries']));
    }
});

runTest('LoginThrottle::next() compte, bloque au seuil et repart après 15 minutes (EF-02)', static function (): void {
    $now = 1_700_000_000;
    $failures = 0;
    $expires = $now;
    for ($i = 1; $i <= 5; $i++) {
        $state = \App\Models\LoginThrottle::next($failures, $expires, $now + $i, 5, true);
        assertTrue($state['allowed'], 'Essai ' . $i . ' autorisé.');
        [$failures, $expires] = [$state['failures'], $state['expires']];
    }
    assertSame($now + 5 + 900, $expires, 'Blocage de 15 minutes après le dernier échec.');
    $blocked = \App\Models\LoginThrottle::next($failures, $expires, $now + 600, 5, true);
    assertTrue(!$blocked['allowed'], 'Sixième essai refusé.');
    assertSame($expires, $blocked['expires'], 'Un essai refusé ne prolonge pas le blocage.');
    assertSame(1, \App\Models\LoginThrottle::next($failures, $expires, $expires, 5, true)['failures'], 'Compteur remis à zéro.');
    assertSame($now + 100, \App\Models\LoginThrottle::next(3, $now + 100, $now, 30, false)['expires'], 'Fenêtre fixe pour une adresse.');
});

runTest('LoginThrottle::normalizeIp() regroupe les adresses équivalentes', static function (): void {
    assertSame('10.0.0.1', \App\Models\LoginThrottle::normalizeIp('10.0.0.1'));
    assertSame('10.0.0.1', \App\Models\LoginThrottle::normalizeIp('::ffff:10.0.0.1'));
    assertSame(\App\Models\LoginThrottle::normalizeIp('2001:db8::1'), \App\Models\LoginThrottle::normalizeIp('2001:db8::ffff:9'));
    assertTrue(\App\Models\LoginThrottle::normalizeIp('2001:db8::1') !== \App\Models\LoginThrottle::normalizeIp('2001:db8:0:1::1'));
    assertSame('inconnue', \App\Models\LoginThrottle::normalizeIp(null));
});

runTest('config.php : seule la valeur « local » quitte le mode production', static function () use ($rootDir): void {
    foreach (['local' => 'local', ' LOCAL ' => 'local', 'prod' => 'production', 'production' => 'production', 'dev' => 'production', '' => 'production'] as $value => $expected) {
        $code = '$_ENV["APP_ENV"] = ' . var_export((string) $value, true) . '; $c = require ' . var_export($rootDir . '/src/Core/config.php', true) . '; echo $c["app"]["env"], ini_get("display_errors");';
        $file = tempnam(sys_get_temp_dir(), 'env');
        file_put_contents($file, '<?php ' . $code);
        $output = shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($file));
        unlink($file);
        assertSame($expected . ($expected === 'local' ? '1' : '0'), $output, 'APP_ENV=' . $value);
    }
});

runTest('Auth applique l’expiration 30 minutes (EF-03)', static function (): void {
    $now = 1_700_000_000;

    assertTrue(!\App\Core\Auth::isSessionExpired($now - 1799, 1800, $now), 'Session active à 29m59s.');
    assertTrue(\App\Core\Auth::isSessionExpired($now - 1801, 1800, $now), 'Session expirée après 30m01s.');
    assertTrue(\App\Core\Auth::isSessionExpired(null, 1800, $now), 'Session sans activité considérée expirée.');
});

runTest('Auth::canRoleAccess() respecte strictement la matrice RBAC section 3 du SRS', static function (): void {
    // /users, /settings, /audit : ADMIN uniquement
    assertTrue(\App\Core\Auth::canRoleAccess('ADMIN', false, 'users', true));
    assertTrue(!\App\Core\Auth::canRoleAccess('ADMINISTRATIF', false, 'users'));
    assertTrue(!\App\Core\Auth::canRoleAccess('PEDAGOGIQUE', false, 'users'));
    assertTrue(!\App\Core\Auth::canRoleAccess('PEDAGOGIQUE', true, 'users'));
    assertTrue(!\App\Core\Auth::canRoleAccess('ADMINISTRATIF', false, 'audit'));

    // Congés décision : ADMIN et ADMINISTRATIF
    assertTrue(\App\Core\Auth::canRoleAccess('ADMIN', false, 'leaves_decide', true));
    assertTrue(\App\Core\Auth::canRoleAccess('ADMINISTRATIF', false, 'leaves_decide', true));
    assertTrue(!\App\Core\Auth::canRoleAccess('PEDAGOGIQUE', true, 'leaves_decide'));

    // Emplois du temps / matières : Coordinateur gère, Pédagogique consulte
    assertTrue(\App\Core\Auth::canRoleAccess('PEDAGOGIQUE', true, 'timetables', true));
    assertTrue(!\App\Core\Auth::canRoleAccess('PEDAGOGIQUE', false, 'timetables', true));
    assertTrue(\App\Core\Auth::canRoleAccess('PEDAGOGIQUE', true, 'subjects', true));
    assertTrue(!\App\Core\Auth::canRoleAccess('ADMINISTRATIF', false, 'subjects', true));

    // Plans de cours : Administratif exclu, Admin et Coordinateur valident
    assertTrue(!\App\Core\Auth::canRoleAccess('ADMINISTRATIF', false, 'lesson_plans'));
    assertTrue(\App\Core\Auth::canRoleAccess('ADMIN', false, 'lesson_plans', true));
    assertTrue(\App\Core\Auth::canRoleAccess('PEDAGOGIQUE', true, 'lesson_plans', true));
    assertTrue(\App\Core\Auth::canRoleAccess('PEDAGOGIQUE', false, 'lesson_plans'));
    assertTrue(!\App\Core\Auth::canRoleAccess('PEDAGOGIQUE', false, 'lesson_plans', true));

    // Rapports : Pédagogique simple exclu
    assertTrue(!\App\Core\Auth::canRoleAccess('PEDAGOGIQUE', false, 'reports'));
    assertTrue(\App\Core\Auth::canRoleAccess('PEDAGOGIQUE', true, 'reports'));
});

runTest('Csrf::verify() accepte le jeton valide et rejette les jetons falsifiés', static function (): void {
    $_SESSION['_csrf_token'] = 'a1b2c3d4e5f6g7h8i9j0k1l2m3n4o5p6';
    assertTrue(\App\Core\Csrf::verify('a1b2c3d4e5f6g7h8i9j0k1l2m3n4o5p6'));
    assertTrue(!\App\Core\Csrf::verify('invalide'));
    assertTrue(!\App\Core\Csrf::verify(''));
    assertTrue(!\App\Core\Csrf::verify(null));
});

runTest('Les contrôleurs et vues du Prompt 5 existent et ne contiennent aucun JavaScript', static function () use ($rootDir): void {
    $files = [
        'src/Controllers/AuthController.php',
        'src/Controllers/UserController.php',
        'src/Controllers/AuditController.php',
        'views/auth/login.php',
        'views/auth/password.php',
        'views/auth/profile.php',
        'views/users/index.php',
        'views/users/form.php',
        'views/users/reset_password.php',
        'views/audit/index.php',
        'views/errors/403.php',
    ];

    foreach ($files as $relPath) {
        $fullPath = $rootDir . '/' . $relPath;
        assertTrue(is_file($fullPath), 'Fichier manquant : ' . $relPath);
        $content = file_get_contents($fullPath);
        assertTrue($content !== false && !str_contains($content, '<script'), 'Balise <script> interdite dans ' . $relPath);
    }
});

// -----------------------------------------------------------------------------
// 7. Départements et dossiers du personnel (Prompt 6)
// -----------------------------------------------------------------------------
require_once $rootDir . '/src/Models/Department.php';
require_once $rootDir . '/src/Models/Staff.php';

runTest('Department::validateName() contrôle le nom obligatoire et sa longueur (EF-08)', static function (): void {
    assertTrue(\App\Models\Department::validateName('') !== [], 'Un nom vide doit être refusé.');
    assertTrue(\App\Models\Department::validateName('A') !== [], 'Un nom trop court doit être refusé.');
    assertSame([], \App\Models\Department::validateName('Informatique & Réseaux'));
});

runTest('Staff::validateFields() valide e-mail, fonction et département obligatoires (EF-09)', static function (): void {
    $invalid = \App\Models\Staff::validateFields([
        'name' => '',
        'phone' => '',
        'email' => 'non-valide',
        'address' => '',
        'position' => '',
        'department_id' => 0,
    ]);
    assertTrue(count($invalid) >= 4, 'Les 4 champs obligatoires invalides doivent remonter une erreur.');

    $valid = \App\Models\Staff::validateFields([
        'name' => 'Marie Kouamé',
        'phone' => '+237 699 00 00 01',
        'email' => 'marie.kouame@etablissement.local',
        'address' => 'Quartier Bastos',
        'position' => 'Secrétaire générale',
        'department_id' => 1,
    ]);
    assertSame([], $valid, 'Un dossier complet valide ne doit produire aucune erreur.');
    assertSame(25, \App\Models\Staff::PER_PAGE, 'Pagination attendue par 25 (ENF-06).');
});

runTest('Les contrôleurs et vues du Prompt 6 existent et ne contiennent aucun JavaScript', static function () use ($rootDir): void {
    $files = [
        'src/Models/Department.php',
        'src/Models/Staff.php',
        'src/Controllers/DepartmentController.php',
        'src/Controllers/StaffController.php',
        'views/departments/index.php',
        'views/departments/form.php',
        'views/staff/index.php',
        'views/staff/form.php',
        'views/staff/show.php',
    ];

    foreach ($files as $relPath) {
        $fullPath = $rootDir . '/' . $relPath;
        assertTrue(is_file($fullPath), 'Fichier manquant : ' . $relPath);
        $content = file_get_contents($fullPath);
        assertTrue($content !== false && !str_contains($content, '<script'), 'Balise <script> interdite dans ' . $relPath);
    }
});

// -----------------------------------------------------------------------------
// 8. Présences quotidiennes et demandes de congé (Prompt 7)
// -----------------------------------------------------------------------------
require_once $rootDir . '/src/Models/Attendance.php';
require_once $rootDir . '/src/Models/LeaveRequest.php';

runTest('Attendance::selfEntryForbiddenId() réserve l’auto-saisie à la direction', static function (): void {
    assertSame(2, \App\Models\Attendance::selfEntryForbiddenId('ADMINISTRATIF', 2));
    assertSame(null, \App\Models\Attendance::selfEntryForbiddenId('ADMIN', 1));
    assertSame(null, \App\Models\Attendance::selfEntryForbiddenId('ADMINISTRATIF', null), 'Compte sans dossier.');
});

runTest('Attendance::validateDate() refuse toute date future et les dates invalides (EF-12)', static function (): void {
    assertSame([], \App\Models\Attendance::validateDate('2026-12-28', '2026-12-28'));
    assertSame([], \App\Models\Attendance::validateDate('2026-12-27', '2026-12-28'));
    assertTrue(\App\Models\Attendance::validateDate('2026-12-29', '2026-12-28') !== [], 'Une date future doit être refusée.');
    assertTrue(\App\Models\Attendance::validateDate('2026-02-30', '2026-12-28') !== [], 'Une date inexistante doit être refusée.');
    assertTrue(!\App\Models\Attendance::isValidStatus('inconnu'), 'Un statut invalide doit être refusé.');
    assertTrue(\App\Models\Attendance::isValidStatus('present'));
    assertSame(25, \App\Models\Attendance::PER_PAGE);
});

runTest('LeaveRequest contrôle la période, les chevauchements et interdit l’auto-décision (EF-14 à EF-16)', static function (): void {
    assertTrue(\App\Models\LeaveRequest::validateRequest('2027-02-10', '2027-02-05', 'Repos') !== [], 'Fin < début doit être refusé.');
    assertSame([], \App\Models\LeaveRequest::validateRequest('2027-02-05', '2027-02-05', 'Rendez-vous'));

    assertTrue(\App\Models\LeaveRequest::datesOverlap('2027-02-01', '2027-02-05', '2027-02-05', '2027-02-08'), 'Chevauchement le même jour attendu.');
    assertTrue(!\App\Models\LeaveRequest::datesOverlap('2027-02-01', '2027-02-05', '2027-02-06', '2027-02-08'), 'Périodes contiguës acceptées.');

    assertTrue(!\App\Models\LeaveRequest::canDecide(4, 4, 'en_attente'), 'Auto-décision interdite.');
    assertTrue(\App\Models\LeaveRequest::canDecide(4, 1, 'en_attente'), 'Décision par un autre responsable autorisée.');
    assertTrue(!\App\Models\LeaveRequest::canDecide(4, 1, 'approuve'), 'Demande déjà traitée non modifiable.');

    assertTrue(\App\Models\LeaveRequest::canCancel(4, 4, 'en_attente'), 'Annulation de sa propre demande en attente autorisée.');
    assertTrue(!\App\Models\LeaveRequest::canCancel(4, 4, 'approuve'), 'Annulation refusée après approbation.');
    assertTrue(!\App\Models\LeaveRequest::canCancel(4, 2, 'en_attente'), 'Annulation de la demande d’un autre interdite.');
});

runTest('Les contrôleurs et vues du Prompt 7 existent et ne contiennent aucun JavaScript', static function () use ($rootDir): void {
    $files = [
        'src/Models/Attendance.php',
        'src/Models/LeaveRequest.php',
        'src/Controllers/AttendanceController.php',
        'src/Controllers/LeaveController.php',
        'views/attendance/index.php',
        'views/attendance/history.php',
        'views/leaves/index.php',
        'views/leaves/form.php',
    ];

    foreach ($files as $relPath) {
        $fullPath = $rootDir . '/' . $relPath;
        assertTrue(is_file($fullPath), 'Fichier manquant : ' . $relPath);
        $content = file_get_contents($fullPath);
        assertTrue($content !== false && !str_contains($content, '<script'), 'Balise <script> interdite dans ' . $relPath);
    }
});

// -----------------------------------------------------------------------------
// 9. Suivi des tâches et transitions (Prompt 8)
// -----------------------------------------------------------------------------
require_once $rootDir . '/src/Models/Task.php';

runTest('Task::evaluateTransition() autorise exactement le tableau de la section 3.4', static function (): void {
    // 1. a_faire -> en_cours : responsable uniquement
    assertTrue(\App\Models\Task::evaluateTransition('a_faire', 'en_cours', true, false, false)['allowed']);
    assertTrue(!\App\Models\Task::evaluateTransition('a_faire', 'en_cours', false, true, true)['allowed']);

    // 2. en_cours -> terminee : responsable uniquement
    assertTrue(\App\Models\Task::evaluateTransition('en_cours', 'terminee', true, false, false)['allowed']);
    assertTrue(!\App\Models\Task::evaluateTransition('en_cours', 'terminee', false, true, true)['allowed']);

    // 3. terminee -> validee : créateur ou admin uniquement
    assertTrue(\App\Models\Task::evaluateTransition('terminee', 'validee', false, true, false)['allowed']);
    assertTrue(\App\Models\Task::evaluateTransition('terminee', 'validee', false, false, true)['allowed']);
    assertTrue(!\App\Models\Task::evaluateTransition('terminee', 'validee', true, false, false)['allowed']);

    // 4. terminee -> en_cours (renvoi) : créateur ou admin avec commentaire obligatoire
    assertTrue(!\App\Models\Task::evaluateTransition('terminee', 'en_cours', false, true, false, '')['allowed']);
    assertTrue(!\App\Models\Task::evaluateTransition('terminee', 'en_cours', true, false, false, 'motif')['allowed']);
    assertTrue(\App\Models\Task::evaluateTransition('terminee', 'en_cours', false, true, false, 'À compléter')['allowed']);
    assertTrue(\App\Models\Task::evaluateTransition('terminee', 'en_cours', false, false, true, 'Précision requise')['allowed']);

    // 5. a_faire / en_cours -> annulee : créateur ou admin uniquement
    assertTrue(\App\Models\Task::evaluateTransition('a_faire', 'annulee', false, true, false)['allowed']);
    assertTrue(\App\Models\Task::evaluateTransition('en_cours', 'annulee', false, false, true)['allowed']);
    assertTrue(!\App\Models\Task::evaluateTransition('a_faire', 'annulee', true, false, false)['allowed']);
    assertTrue(!\App\Models\Task::evaluateTransition('terminee', 'annulee', false, false, true)['allowed']);
});

runTest('Task::evaluateTransition() refuse toute transition sautée ou depuis un état terminal', static function (): void {
    assertTrue(!\App\Models\Task::evaluateTransition('a_faire', 'terminee', true, true, true)['allowed']);
    assertTrue(!\App\Models\Task::evaluateTransition('a_faire', 'validee', true, true, true)['allowed']);
    assertTrue(!\App\Models\Task::evaluateTransition('en_cours', 'validee', true, true, true)['allowed']);
    assertTrue(!\App\Models\Task::evaluateTransition('en_cours', 'a_faire', true, true, true)['allowed']);
    assertTrue(!\App\Models\Task::evaluateTransition('validee', 'en_cours', true, true, true, 'reopen')['allowed']);
    assertTrue(!\App\Models\Task::evaluateTransition('validee', 'annulee', true, true, true)['allowed']);
    assertTrue(!\App\Models\Task::evaluateTransition('annulee', 'a_faire', true, true, true)['allowed']);
    assertTrue(!\App\Models\Task::evaluateTransition('annulee', 'en_cours', true, true, true)['allowed']);
});

runTest('Task::isOverdue() signale uniquement les tâches a_faire ou en_cours échues (EF-21)', static function (): void {
    assertTrue(\App\Models\Task::isOverdue('2026-12-27', 'a_faire', '2026-12-28'));
    assertTrue(\App\Models\Task::isOverdue('2026-12-27', 'en_cours', '2026-12-28'));
    assertTrue(!\App\Models\Task::isOverdue('2026-12-28', 'a_faire', '2026-12-28'));
    assertTrue(!\App\Models\Task::isOverdue('2026-12-27', 'terminee', '2026-12-28'));
    assertTrue(!\App\Models\Task::isOverdue('2026-12-27', 'validee', '2026-12-28'));
    assertTrue(!\App\Models\Task::isOverdue('2026-12-27', 'annulee', '2026-12-28'));
    assertSame(25, \App\Models\Task::PER_PAGE);
});

runTest('Les contrôleurs et vues du Prompt 8 existent et ne contiennent aucun JavaScript', static function () use ($rootDir): void {
    $files = [
        'src/Models/Task.php',
        'src/Controllers/TaskController.php',
        'views/tasks/index.php',
        'views/tasks/form.php',
        'views/tasks/show.php',
    ];

    foreach ($files as $relPath) {
        $fullPath = $rootDir . '/' . $relPath;
        assertTrue(is_file($fullPath), 'Fichier manquant : ' . $relPath);
        $content = file_get_contents($fullPath);
        assertTrue($content !== false && !str_contains($content, '<script'), 'Balise <script> interdite dans ' . $relPath);
    }
});

// -----------------------------------------------------------------------------
// 10. Matières et affectations (Prompt 9)
// -----------------------------------------------------------------------------
require_once $rootDir . '/src/Models/Subject.php';
require_once $rootDir . '/src/Models/TeachingAssignment.php';

runTest('Subject::validate() contrôle le nom et le département obligatoires (EF-23)', static function (): void {
    assertTrue(\App\Models\Subject::validate('', 1) !== [], 'Un nom de matière vide doit être refusé.');
    assertTrue(\App\Models\Subject::validate('A', 1) !== [], 'Un nom trop court doit être refusé.');
    assertTrue(\App\Models\Subject::validate('Algorithmique', 0) !== [], 'Le département est obligatoire.');
    assertSame([], \App\Models\Subject::validate('Bases de données MySQL', 2));
});

runTest('TeachingAssignment::validate() et RBAC matières/affectations (EF-24)', static function (): void {
    assertSame('DEV-1A', \App\Models\TeachingAssignment::normalizeClassLabel('  DEV-1A  '));
    assertTrue(\App\Models\TeachingAssignment::validate(0, 1, 'DEV-1A') !== []);
    assertTrue(\App\Models\TeachingAssignment::validate(4, 0, 'DEV-1A') !== []);
    assertTrue(\App\Models\TeachingAssignment::validate(4, 1, '') !== []);
    assertSame([], \App\Models\TeachingAssignment::validate(4, 1, 'DEV-1A'));
    assertSame(25, \App\Models\TeachingAssignment::PER_PAGE);

    // RBAC : ADMIN et COORDINATEUR gèrent ; ADMINISTRATIF et PÉDAGOGIQUE consultent
    assertTrue(\App\Core\Auth::canRoleAccess('ADMIN', false, 'assignments', true));
    assertTrue(\App\Core\Auth::canRoleAccess('PEDAGOGIQUE', true, 'assignments', true));
    assertTrue(!\App\Core\Auth::canRoleAccess('ADMINISTRATIF', false, 'assignments', true));
    assertTrue(\App\Core\Auth::canRoleAccess('ADMINISTRATIF', false, 'assignments'));
    assertTrue(!\App\Core\Auth::canRoleAccess('PEDAGOGIQUE', false, 'assignments', true));
    assertTrue(\App\Core\Auth::canRoleAccess('PEDAGOGIQUE', false, 'assignments'));
});

runTest('Les contrôleurs et vues du Prompt 9 existent et ne contiennent aucun JavaScript', static function () use ($rootDir): void {
    $files = [
        'src/Models/Subject.php',
        'src/Models/TeachingAssignment.php',
        'src/Controllers/SubjectController.php',
        'src/Controllers/AssignmentController.php',
        'views/subjects/index.php',
        'views/subjects/form.php',
        'views/assignments/index.php',
        'views/assignments/form.php',
    ];

    foreach ($files as $relPath) {
        $fullPath = $rootDir . '/' . $relPath;
        assertTrue(is_file($fullPath), 'Fichier manquant : ' . $relPath);
        $content = file_get_contents($fullPath);
        assertTrue($content !== false && !str_contains($content, '<script'), 'Balise <script> interdite dans ' . $relPath);
    }
});

// -----------------------------------------------------------------------------
// 11. Emplois du temps et conflits (Prompt 10)
// -----------------------------------------------------------------------------
require_once $rootDir . '/src/Models/Timetable.php';

runTest('Timetable::timesOverlap() refuse les chevauchements et accepte deux cours consécutifs (section 5)', static function (): void {
    assertTrue(\App\Models\Timetable::timesOverlap('08:00', '10:00', '09:00', '11:00'), '08:00-10:00 et 09:00-11:00 doivent être refusés.');
    assertTrue(!\App\Models\Timetable::timesOverlap('08:00', '10:00', '10:00', '12:00'), '08:00-10:00 et 10:00-12:00 consécutifs doivent être acceptés.');
    assertTrue(!\App\Models\Timetable::timesOverlap('10:00', '12:00', '08:00', '10:00'));
});

runTest('Timetable::detectConflictsInMemory() détecte enseignant, salle et classe (EF-25)', static function (): void {
    $existing = [
        [
            'timetable_id' => 1,
            'staff_id' => 4,
            'subject_id' => 1,
            'class_label' => 'DEV-1A',
            'day' => 'lundi',
            'start_time' => '08:00:00',
            'end_time' => '10:00:00',
            'room' => 'Salle B1',
        ],
    ];

    // Même salle 09:00-11:00 -> conflit
    $roomConflict = \App\Models\Timetable::detectConflictsInMemory($existing, [
        'staff_id' => 5,
        'class_label' => 'COMPTA-1B',
        'day' => 'lundi',
        'start_time' => '09:00',
        'end_time' => '11:00',
        'room' => 'salle b1',
    ]);
    assertSame(1, count($roomConflict));
    assertTrue(in_array('salle déjà occupée', $roomConflict[0]['reasons'], true));

    // Même salle, même enseignant, même classe, créneau consécutif 10:00-12:00 -> accepté
    $consecutive = \App\Models\Timetable::detectConflictsInMemory($existing, [
        'staff_id' => 4,
        'class_label' => 'DEV-1A',
        'day' => 'lundi',
        'start_time' => '10:00',
        'end_time' => '12:00',
        'room' => 'Salle B1',
    ]);
    assertSame(0, count($consecutive));

    // Édition du créneau lui-même (excludeId = 1) -> aucun faux conflit
    $selfEdit = \App\Models\Timetable::detectConflictsInMemory($existing, [
        'staff_id' => 4,
        'class_label' => 'DEV-1A',
        'day' => 'lundi',
        'start_time' => '08:30',
        'end_time' => '10:30',
        'room' => 'Salle B1',
    ], 1);
    assertSame(0, count($selfEdit));
});

runTest('Timetable::validateSlot() refuse une fin antérieure ou égale au début', static function (): void {
    assertTrue(\App\Models\Timetable::validateSlot([
        'staff_id' => 4,
        'subject_id' => 1,
        'class_label' => 'DEV-1A',
        'room' => 'Salle B1',
        'day' => 'lundi',
        'start_time' => '10:00',
        'end_time' => '09:00',
    ]) !== []);
    assertSame([], \App\Models\Timetable::validateSlot([
        'staff_id' => 4,
        'subject_id' => 1,
        'class_label' => 'DEV-1A',
        'room' => 'Salle B1',
        'day' => 'lundi',
        'start_time' => '10:00',
        'end_time' => '12:00',
    ]));
});

runTest('Les contrôleurs et vues du Prompt 10 existent et ne contiennent aucun JavaScript', static function () use ($rootDir): void {
    $files = [
        'src/Models/Timetable.php',
        'src/Controllers/TimetableController.php',
        'views/timetables/index.php',
        'views/timetables/form.php',
        'views/timetables/print.php',
    ];

    foreach ($files as $relPath) {
        $fullPath = $rootDir . '/' . $relPath;
        assertTrue(is_file($fullPath), 'Fichier manquant : ' . $relPath);
        $content = file_get_contents($fullPath);
        assertTrue($content !== false && !str_contains($content, '<script'), 'Balise <script> interdite dans ' . $relPath);
    }
});

// -----------------------------------------------------------------------------
// 12. Plans de cours (Prompt 11)
// -----------------------------------------------------------------------------
require_once $rootDir . '/src/Models/LessonPlan.php';

runTest('LessonPlan::canView() isole chaque enseignant et bloque ADMINISTRATIF (EF-27 / ENF-05)', static function (): void {
    $planPauline = ['plan_id' => 1, 'staff_id' => 4, 'status' => 'soumis'];
    assertTrue(\App\Models\LessonPlan::canView($planPauline, 4, 'PEDAGOGIQUE', false));
    assertTrue(!\App\Models\LessonPlan::canView($planPauline, 5, 'PEDAGOGIQUE', false), 'Ouvrir le plan d’un autre doit être refusé (403).');
    assertTrue(!\App\Models\LessonPlan::canView($planPauline, 2, 'ADMINISTRATIF', false));
    assertTrue(\App\Models\LessonPlan::canView($planPauline, 3, 'PEDAGOGIQUE', true));
    assertTrue(\App\Models\LessonPlan::canView($planPauline, null, 'ADMIN', false));
});

runTest('LessonPlan::canReview() interdit l’auto-validation même au COORDINATEUR (EF-28)', static function (): void {
    $planPauline = ['plan_id' => 1, 'staff_id' => 4, 'status' => 'soumis'];
    $planAline = ['plan_id' => 3, 'staff_id' => 3, 'status' => 'soumis'];
    assertTrue(\App\Models\LessonPlan::canReview($planPauline, 3, 'PEDAGOGIQUE', true));
    assertTrue(\App\Models\LessonPlan::canReview($planPauline, null, 'ADMIN', false));
    assertTrue(!\App\Models\LessonPlan::canReview($planAline, 3, 'PEDAGOGIQUE', true), 'Un coordinateur ne valide jamais son propre plan.');
    assertTrue(!\App\Models\LessonPlan::canReview($planPauline, 4, 'PEDAGOGIQUE', false));
    assertTrue(!\App\Models\LessonPlan::canReview(['plan_id' => 1, 'staff_id' => 4, 'status' => 'brouillon'], null, 'ADMIN', false));
});

runTest('LessonPlan::validateReview() exige un commentaire lors du renvoi (EF-28)', static function (): void {
    assertTrue(\App\Models\LessonPlan::validateReview('a_corriger', '   ') !== []);
    assertSame([], \App\Models\LessonPlan::validateReview('a_corriger', 'Précisez les exercices prévus.'));
    assertSame([], \App\Models\LessonPlan::validateReview('valide', ''));
    assertTrue(\App\Models\LessonPlan::validateReview('autre', 'ok') !== []);
});

runTest('LessonPlan::canEdit() et validate() protègent les brouillons et plans à corriger', static function (): void {
    assertTrue(\App\Models\LessonPlan::canEdit(['staff_id' => 4, 'status' => 'brouillon'], 4));
    assertTrue(\App\Models\LessonPlan::canEdit(['staff_id' => 4, 'status' => 'a_corriger'], 4));
    assertTrue(!\App\Models\LessonPlan::canEdit(['staff_id' => 4, 'status' => 'soumis'], 4));
    assertTrue(!\App\Models\LessonPlan::canEdit(['staff_id' => 4, 'status' => 'brouillon'], 5));
    assertSame([], \App\Models\LessonPlan::validate([
        'staff_id' => 4,
        'subject_id' => 1,
        'topic' => 'Modélisation relationnelle',
        'date' => '2027-01-04',
        'content' => 'Objectifs pédagogiques et exercices pratiques.',
    ]));
});

runTest('Les contrôleurs et vues du Prompt 11 existent et ne contiennent aucun JavaScript', static function () use ($rootDir): void {
    $files = [
        'src/Models/LessonPlan.php',
        'src/Controllers/LessonPlanController.php',
        'views/lesson_plans/index.php',
        'views/lesson_plans/form.php',
        'views/lesson_plans/show.php',
    ];

    foreach ($files as $relPath) {
        $fullPath = $rootDir . '/' . $relPath;
        assertTrue(is_file($fullPath), 'Fichier manquant : ' . $relPath);
        $content = file_get_contents($fullPath);
        assertTrue($content !== false && !str_contains($content, '<script'), 'Balise <script> interdite dans ' . $relPath);
    }
});

// -----------------------------------------------------------------------------
// 13. Non-régression après l'audit du code
// -----------------------------------------------------------------------------
require_once $rootDir . '/src/Core/Database.php';

runTest('Les modèles n’appellent que des méthodes existantes de Database', static function () use ($rootDir): void {
    foreach (glob($rootDir . '/src/Models/*.php') ?: [] as $file) {
        preg_match_all('/\bDatabase::(\w+)\(/', (string) file_get_contents($file), $matches);
        foreach (array_unique($matches[1]) as $method) {
            assertTrue(method_exists(\App\Core\Database::class, $method), basename($file) . ' : Database::' . $method . '() n’existe pas.');
        }
    }
});

runTest('Task::resolveProgress() fige l’avancement hors des tâches ouvertes (EF-19)', static function (): void {
    assertSame(40, \App\Models\Task::resolveProgress('en_cours', 'en_cours', 10, 40, true));
    assertSame(10, \App\Models\Task::resolveProgress('en_cours', 'en_cours', 10, 40, false), 'Le créateur ne modifie pas l’avancement.');
    assertSame(100, \App\Models\Task::resolveProgress('en_cours', 'terminee', 10, 40, true));
    assertSame(100, \App\Models\Task::resolveProgress('validee', 'validee', 100, 10, true));
    assertSame(30, \App\Models\Task::resolveProgress('en_cours', 'annulee', 30, 90, true));
});

runTest('Task::canAssign() limite le coordinateur à son département', static function (): void {
    assertTrue(\App\Models\Task::canAssign('ADMIN', false, null, 3));
    assertTrue(\App\Models\Task::canAssign('ADMINISTRATIF', false, 1, 3));
    assertTrue(\App\Models\Task::canAssign('PEDAGOGIQUE', true, 2, 2));
    assertTrue(!\App\Models\Task::canAssign('PEDAGOGIQUE', true, 2, 3));
    assertTrue(!\App\Models\Task::canAssign('PEDAGOGIQUE', true, null, 3));
    assertTrue(!\App\Models\Task::canAssign('PEDAGOGIQUE', false, 2, 2));
});

runTest('is_iso_date() refuse les formats et dates invalides', static function (): void {
    assertTrue(is_iso_date('2028-02-29'));
    assertTrue(!is_iso_date('2026-02-29'));
    assertTrue(!is_iso_date('2026-13-45'));
    assertTrue(!is_iso_date("2026-01-01\n"));
});

// -----------------------------------------------------------------------------
// 14. Notifications et tableaux de bord (Prompt 12)
// -----------------------------------------------------------------------------
runTest('Task::notificationRecipients() prévient responsable et créateur, jamais l’auteur (EF-29)', static function (): void {
    assertSame([4], \App\Models\Task::notificationRecipients(1, 1, 4));
    assertSame([1], \App\Models\Task::notificationRecipients(4, 1, 4));
    assertSame([4, 3], \App\Models\Task::notificationRecipients(1, 3, 4), 'Un administrateur tiers prévient les deux.');
    assertSame([], \App\Models\Task::notificationRecipients(3, 3, 3));
    assertSame([3], \App\Models\Task::notificationRecipients(1, 3, null), 'Un responsable sans compte est ignoré.');
});

runTest('Task::updateMessage() décrit le changement réel (EF-29)', static function (): void {
    $message = static fn (string $from, string $to, int $a, int $b): string => \App\Models\Task::updateMessage('T', $from, $to, $a, $b);
    assertTrue(str_contains($message('a_faire', 'en_cours', 0, 0), '« En cours »'));
    assertTrue(str_contains($message('en_cours', 'terminee', 40, 100), '« Terminée »'));
    assertTrue(str_contains($message('terminee', 'en_cours', 100, 100), 'renvoyée'));
    assertTrue(str_contains($message('en_cours', 'en_cours', 10, 40), '40 %'));
    assertTrue(str_contains($message('en_cours', 'en_cours', 40, 40), 'commentaire'));
});

runTest('Timetable::dayKey() donne le jour français d’une date (EF-30)', static function (): void {
    assertSame('lundi', \App\Models\Timetable::dayKey('2026-12-28'));
    assertSame('dimanche', \App\Models\Timetable::dayKey('2027-01-03'));
});

runTest('bar_percent() reste entre 0 et 100 sans division par zéro', static function (): void {
    assertSame(0, bar_percent(3, 0));
    assertSame(33, bar_percent(1, 3));
    assertSame(100, bar_percent(9, 3));
    assertSame(0, bar_percent(-1, 3));
});

runTest('Le menu affiche le compteur de notifications non lues (EF-29)', static function () use ($testInstitution): void {
    $render = static fn (int $unread): string => View::render('partials/bars', [
        'bars' => ['<b>x</b>' => 2],
        'max' => 4,
        'title' => 'T',
        'institution' => $testInstitution,
        'user' => ['name' => 'N', 'role' => 'ADMIN', 'is_coordinator' => false, 'unread_notifications' => $unread],
    ], 'layout');
    assertTrue(str_contains($render(7), '<span class="nav-count">7<'), 'Compteur absent.');
    assertTrue(!str_contains($render(0), 'nav-count'), 'Aucun compteur attendu à zéro.');
    assertTrue(str_contains($render(0), 'width: 50%') && !str_contains($render(0), '<b>x</b>'), 'Barre incorrecte ou non échappée.');
});

runTest('Les fichiers du Prompt 12 existent et ne contiennent aucun JavaScript', static function () use ($rootDir): void {
    foreach (['src/Models/Notification.php', 'src/Controllers/NotificationController.php', 'src/Controllers/DashboardController.php', 'views/notifications/index.php', 'views/dashboard/administrative.php', 'views/dashboard/teaching.php', 'views/partials/bars.php'] as $relPath) {
        assertTrue(is_file($rootDir . '/' . $relPath), 'Fichier manquant : ' . $relPath);
        assertTrue(!str_contains((string) file_get_contents($rootDir . '/' . $relPath), '<script'), 'Balise <script> interdite dans ' . $relPath);
    }
});

runTest('Staff::archiveRefusal() protège son propre dossier et ceux des administrateurs (EF-11)', static function (): void {
    assertTrue(\App\Models\Staff::archiveRefusal('ADMIN', 1, 1, 'ADMIN') !== null, 'Son propre dossier.');
    assertTrue(\App\Models\Staff::archiveRefusal('ADMINISTRATIF', 2, 1, 'ADMIN') !== null, 'Dossier d’un administrateur.');
    assertSame(null, \App\Models\Staff::archiveRefusal('ADMIN', 1, 5, 'ADMIN'));
    assertSame(null, \App\Models\Staff::archiveRefusal('ADMINISTRATIF', 2, 4, 'PEDAGOGIQUE'));
    assertSame(null, \App\Models\Staff::archiveRefusal('ADMINISTRATIF', 2, null, null), 'Dossier sans compte.');
});

// -----------------------------------------------------------------------------
// 15. Rapports et paramètres (Prompt 13)
// -----------------------------------------------------------------------------
require_once $rootDir . '/src/Models/Report.php';

runTest('Report::allowedTypes() respecte la matrice des rapports', static function (): void {
    assertSame(4, count(\App\Models\Report::allowedTypes('ADMIN', false)));
    assertSame(['presences', 'conges', 'taches'], \App\Models\Report::allowedTypes('ADMINISTRATIF', false));
    assertSame(['charge', 'taches'], \App\Models\Report::allowedTypes('PEDAGOGIQUE', true));
    assertSame([], \App\Models\Report::allowedTypes('PEDAGOGIQUE', false));
});

runTest('Report::validatePeriod() contrôle dates, ordre et durée', static function (): void {
    assertSame([], \App\Models\Report::validatePeriod('2028-01-01', '2028-12-31'), 'Année bissextile complète.');
    assertSame(1, count(\App\Models\Report::validatePeriod('2026-02-30', '2026-03-01')));
    assertSame(1, count(\App\Models\Report::validatePeriod('2026-03-02', '2026-03-01')));
    assertSame(1, count(\App\Models\Report::validatePeriod('2026-01-01', '2027-01-02')));
});

runTest('Report::weekdayCounts() compte chaque jour, bornes comprises', static function (): void {
    foreach ([['2026-12-01', '2026-12-31'], ['2026-12-27', '2026-12-28'], ['2026-12-29', '2026-12-29'], ['2028-01-01', '2028-12-31']] as [$from, $to]) {
        $expected = array_fill_keys(array_keys(\App\Models\Timetable::DAYS), 0);
        for ($day = $from; $day <= $to; $day = date('Y-m-d', (int) strtotime($day . ' +1 day'))) {
            $expected[\App\Models\Timetable::dayKey($day)]++;
        }
        assertSame($expected, \App\Models\Report::weekdayCounts($from, $to), $from . ' au ' . $to);
    }
});

runTest('Report::toCsv() produit un CSV UTF-8 protégé contre les formules (EF-32)', static function (): void {
    $csv = \App\Models\Report::toCsv([
        'columns' => [['label' => 'Nom', 'numeric' => false], ['label' => 'Heures', 'numeric' => true]],
        'rows' => [['=HYPERLINK("x")', '1,50'], ['Élodie; "Zoé"', '2,00'], ['@a', '-1']],
        'totals' => ['Total', '3,50'],
    ]);
    assertSame("\xEF\xBB\xBFNom;Heures\r\n\"'=HYPERLINK(\"\"x\"\")\";1,50\r\n\"Élodie; \"\"Zoé\"\"\";2,00\r\n'@a;'-1\r\nTotal;3,50\r\n", $csv);
});

runTest('Setting::validate() contrôle le nom et les coordonnées (EF-33)', static function (): void {
    $ok = ['name' => 'Centre Horizon', 'address' => '', 'phone' => '+237 6 00 00 00 00', 'email' => 'contact@horizon.cm'];
    assertSame([], \App\Models\Setting::validate($ok));
    assertSame(1, count(\App\Models\Setting::validate(['name' => 'A'] + $ok)));
    assertSame(1, count(\App\Models\Setting::validate(['phone' => 'abc'] + $ok)));
    assertSame(1, count(\App\Models\Setting::validate(['email' => 'pas-un-email'] + $ok)));
});

// -----------------------------------------------------------------------------
// 16. Règles métier complémentaires et recette (Prompt 15)
// -----------------------------------------------------------------------------
runTest('Auth::permissionFor() reproduit chaque case de la matrice du SRS (ENF-05)', static function (): void {
    // Ordre : admin, administratif, pédagogique, coordinateur.
    $matrix = [
        'users' => ['manage', 'none', 'none', 'none'],
        'settings' => ['manage', 'none', 'none', 'none'],
        'audit' => ['manage', 'none', 'none', 'none'],
        'departments' => ['manage', 'read', 'read', 'read'],
        'staff' => ['manage', 'manage', 'self', 'self'],
        'attendance' => ['manage', 'manage', 'self', 'self'],
        'leaves_request' => ['self', 'self', 'self', 'self'],
        'leaves_decide' => ['manage', 'manage', 'none', 'none'],
        'tasks' => ['manage', 'manage', 'self', 'manage'],
        'subjects' => ['manage', 'read', 'read', 'manage'],
        'assignments' => ['manage', 'read', 'read', 'manage'],
        'timetables' => ['manage', 'read', 'self', 'manage'],
        'lesson_plans' => ['review', 'none', 'self', 'review'],
        'reports' => ['manage', 'manage', 'none', 'manage'],
    ];
    $roles = [['ADMIN', false], ['ADMINISTRATIF', false], ['PEDAGOGIQUE', false], ['PEDAGOGIQUE', true]];
    foreach ($matrix as $resource => $levels) {
        foreach ($roles as $index => [$role, $isCoordinator]) {
            assertSame($levels[$index], \App\Core\Auth::permissionFor($role, $isCoordinator, $resource), $resource . ' / ' . $role . ($isCoordinator ? ' coordinateur' : ''));
        }
    }
    assertSame('none', \App\Core\Auth::permissionFor('ADMIN', false, 'ressource_inconnue'), 'Ressource inconnue : refus par défaut.');
    assertSame('none', \App\Core\Auth::permissionFor('ROLE_INCONNU', false, 'staff'), 'Rôle inconnu : refus par défaut.');
    assertSame('ADMINISTRATIF', \App\Core\Auth::effectiveRole(['role' => 'ADMINISTRATIF', 'is_coordinator' => 1]), 'Seul un pédagogique peut être coordinateur.');
});

runTest('Attendance::validateBatchEntries() contrôle statut, note et identifiant (EF-12, EF-13)', static function (): void {
    foreach (['present', 'absent', 'retard', 'excuse'] as $status) {
        $result = \App\Models\Attendance::validateBatchEntries([4 => ['status' => $status, 'note' => '  Bus  ']]);
        assertSame([], $result['errors'], $status);
        assertSame([4 => ['status' => $status, 'note' => 'Bus']], $result['clean'], $status);
    }
    foreach ([[4 => ['status' => 'malade']], [4 => ['note' => 'sans statut']], [0 => ['status' => 'present']], ['x' => ['status' => 'present']], [4 => ['status' => 'present', 'note' => str_repeat('é', 256)]]] as $entries) {
        $result = \App\Models\Attendance::validateBatchEntries($entries);
        assertSame(1, count($result['errors']));
        assertSame([], $result['clean'], 'Une ligne refusée ne doit pas être gardée.');
    }
});

runTest('LeaveRequest::validateRequest() exige des dates réelles et un motif (EF-14)', static function (): void {
    assertSame(1, count(\App\Models\LeaveRequest::validateRequest('2027-02-30', '2027-03-02', 'Repos')), '30 février.');
    assertSame(2, count(\App\Models\LeaveRequest::validateRequest('', '', 'Repos')), 'Deux dates absentes.');
    assertSame(1, count(\App\Models\LeaveRequest::validateRequest('2027-03-01', '2027-03-02', '  a ')), 'Motif trop court.');
    assertSame(1, count(\App\Models\LeaveRequest::validateRequest('2027-03-01', '2027-03-02', str_repeat('a', 1001))), 'Motif trop long.');
    assertTrue(\App\Models\LeaveRequest::datesOverlap('2027-02-01', '2027-02-28', '2027-02-10', '2027-02-12'), 'Période contenue dans une autre.');
});

runTest('Task::validateCreate() exige titre, responsable et échéance (EF-17)', static function (): void {
    $valid = ['title' => 'Tâche de recette', 'description' => '', 'assigned_to' => 4, 'department_id' => 0, 'priority' => 'haute', 'due_date' => '2027-01-20'];
    assertSame([], \App\Models\Task::validateCreate($valid), 'Le département et la description sont facultatifs.');
    foreach ([['title' => ''], ['title' => str_repeat('a', 181)], ['assigned_to' => 0], ['due_date' => ''], ['due_date' => '2027-02-30'], ['priority' => 'immediate'], ['description' => str_repeat('a', 5001)]] as $change) {
        assertSame(1, count(\App\Models\Task::validateCreate(array_replace($valid, $change))), (string) key($change));
    }
});

runTest('Task::canCreate() et canView() appliquent les droits de chaque rôle (EF-17, EF-22)', static function (): void {
    assertTrue(\App\Models\Task::canCreate('ADMIN', false) && \App\Models\Task::canCreate('ADMINISTRATIF', false) && \App\Models\Task::canCreate('PEDAGOGIQUE', true));
    assertTrue(!\App\Models\Task::canCreate('PEDAGOGIQUE', false), 'Un formateur ne crée pas de tâche.');

    $task = ['created_by' => 1, 'assigned_to' => 4, 'department_id' => 2];
    assertTrue(\App\Models\Task::canView($task, 9, null, 'ADMIN', false, null), 'Administrateur.');
    assertTrue(\App\Models\Task::canView($task, 8, 4, 'PEDAGOGIQUE', false, 2), 'Responsable.');
    assertTrue(\App\Models\Task::canView($task, 1, 7, 'ADMINISTRATIF', false, 1), 'Créateur.');
    assertTrue(\App\Models\Task::canView($task, 3, 3, 'PEDAGOGIQUE', true, 2), 'Coordinateur du département.');
    assertTrue(!\App\Models\Task::canView($task, 3, 3, 'PEDAGOGIQUE', true, 3), 'Coordinateur d’un autre département.');
    assertTrue(!\App\Models\Task::canView(['department_id' => null] + $task, 3, 3, 'PEDAGOGIQUE', true, null), 'Tâche et coordinateur sans département.');
    assertTrue(!\App\Models\Task::canView($task, 2, 2, 'ADMINISTRATIF', false, 2), 'Administratif tiers.');
    assertTrue(!\App\Models\Task::canView($task, 5, 5, 'PEDAGOGIQUE', false, 2), 'Collègue du même département.');
});

runTest('Task::availableTransitions() ne propose que les choix permis (EF-18, EF-20)', static function (): void {
    $choices = static fn (string $from, bool $assignee, bool $creator, bool $admin): array
        => array_column(\App\Models\Task::availableTransitions($from, $assignee, $creator, $admin), 'status');
    assertSame(['en_cours'], $choices('a_faire', true, false, false), 'Responsable, tâche à faire.');
    assertSame(['annulee'], $choices('a_faire', false, true, false), 'Créateur, tâche à faire.');
    assertSame(['terminee'], $choices('en_cours', true, false, false), 'Responsable, tâche en cours.');
    assertSame([], $choices('terminee', true, false, false), 'Le responsable ne valide pas son travail.');
    assertSame(['en_cours', 'validee'], $choices('terminee', false, true, false), 'Créateur, tâche terminée.');
    assertSame([], $choices('validee', true, true, true), 'Tâche validée : état final.');
    assertSame([], $choices('annulee', true, true, true), 'Tâche annulée : état final.');
});

runTest('Timetable : salle et classe comparées sans espaces en trop, autres jours libres (EF-25)', static function (): void {
    assertSame('Salle 1', \App\Models\TeachingAssignment::normalizeClassLabel("  Salle \t 1 "));
    foreach (['08:00' => 480, '23:59' => 1439, '08:00:00' => 480, '24:00' => null, '8:00' => null, '' => null] as $time => $minutes) {
        assertSame($minutes, \App\Models\Timetable::timeToMinutes((string) $time), (string) $time);
    }
    $slot = ['timetable_id' => 1, 'staff_id' => 4, 'subject_id' => 1, 'class_label' => 'DEV-1A', 'day' => 'lundi', 'start_time' => '08:00', 'end_time' => '10:00', 'room' => 'Salle B1'];
    assertSame(0, count(\App\Models\Timetable::detectConflictsInMemory([$slot], ['day' => 'mardi', 'timetable_id' => 0] + $slot)), 'Même créneau un autre jour.');
    assertSame(0, count(\App\Models\Timetable::detectConflictsInMemory([$slot], $slot, 1)), 'Un créneau modifié n’est pas en conflit avec lui-même.');
});

runTest('LessonPlan : soumission et relecture selon le statut et le rôle (EF-27, EF-28)', static function (): void {
    foreach (['brouillon' => true, 'a_corriger' => true, 'soumis' => false, 'valide' => false] as $status => $expected) {
        assertSame($expected, \App\Models\LessonPlan::canSubmit(['staff_id' => 4, 'status' => $status], 4), $status);
        assertTrue(!\App\Models\LessonPlan::canSubmit(['staff_id' => 4, 'status' => $status], 3), 'Plan d’un collègue : ' . $status);
        assertSame($status === 'soumis', \App\Models\LessonPlan::canReview(['staff_id' => 4, 'status' => $status], 3, 'PEDAGOGIQUE', true), 'Relecture : ' . $status);
    }
    assertTrue(!\App\Models\LessonPlan::canSubmit(['staff_id' => 0, 'status' => 'brouillon'], null), 'Compte sans dossier.');
    assertTrue(\App\Models\LessonPlan::isReviewerRole('ADMIN', false) && \App\Models\LessonPlan::isReviewerRole('PEDAGOGIQUE', true));
    assertTrue(!\App\Models\LessonPlan::isReviewerRole('PEDAGOGIQUE', false) && !\App\Models\LessonPlan::isReviewerRole('ADMINISTRATIF', true));
});

runTest('Database::isIntegrityConflict() reconnaît un doublon simultané, même enveloppé', static function (): void {
    $sqlError = static function (int $code): \PDOException {
        $exception = new \PDOException('SQL');
        $exception->errorInfo = ['23000', $code, 'SQL'];
        return $exception;
    };
    assertTrue(\App\Core\Database::isIntegrityConflict($sqlError(1062)));
    assertTrue(\App\Core\Database::isIntegrityConflict(new RuntimeException('Échec', 0, $sqlError(1451))));
    assertTrue(!\App\Core\Database::isIntegrityConflict($sqlError(1146)), 'Une table absente reste une erreur interne.');
    assertTrue(!str_contains(public_error($sqlError(1146)), 'SQL'), 'Aucun texte SQL affiché.');
    assertSame('Refus métier', public_error(new RuntimeException('Refus métier')));
});

runTest('Créneau sans affectation : réservé à l’administrateur (EF-25)', static function (): void {
    $can = [\App\Models\TeachingAssignment::class, 'canPlanSlot'];
    assertTrue($can(true, 'PEDAGOGIQUE'), 'Coordinateur : accepté avec affectation.');
    assertTrue(!$can(false, 'PEDAGOGIQUE'), 'Coordinateur : refusé sans affectation.');
    assertTrue(!$can(false, 'ADMINISTRATIF'));
    assertTrue($can(false, 'ADMIN'), 'Administrateur : accepté sans affectation.');
});

runTest('docs/recette.md couvre EF-01 à EF-34 et ENF-01 à ENF-10', static function () use ($rootDir): void {
    $lines = file($rootDir . '/docs/recette.md', FILE_IGNORE_NEW_LINES);
    assertTrue(is_array($lines), 'docs/recette.md introuvable.');
    $found = [];
    foreach ($lines as $line) {
        if (preg_match('/^\| (E(?:N)?F-\d{2}) \|/', $line, $match) === 1) {
            $found[] = $match[1];
            assertSame(5, count(explode(' | ', rtrim($line, ' |') . ' | ')) , 'Colonnes de ' . $match[1]);
        }
    }
    $expected = [
        ...array_map(static fn (int $n): string => sprintf('EF-%02d', $n), range(1, 34)),
        ...array_map(static fn (int $n): string => sprintf('ENF-%02d', $n), range(1, 10)),
    ];
    assertSame($expected, $found);
});

echo sprintf("\nRésultat : %d réussi(s), %d échec(s).\n", $passed, $failed);
exit($failed === 0 ? 0 : 1);
