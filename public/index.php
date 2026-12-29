<?php

declare(strict_types=1);

use App\Controllers\AssignmentController;
use App\Controllers\AttendanceController;
use App\Controllers\AuditController;
use App\Controllers\AuthController;
use App\Controllers\DashboardController;
use App\Controllers\DepartmentController;
use App\Controllers\LeaveController;
use App\Controllers\LessonPlanController;
use App\Controllers\NotificationController;
use App\Controllers\ReportController;
use App\Controllers\SettingController;
use App\Controllers\StaffController;
use App\Controllers\SubjectController;
use App\Controllers\TaskController;
use App\Controllers\TimetableController;
use App\Controllers\UserController;
use App\Core\Database;
use App\Core\Router;
use App\Core\View;

$rootDir = dirname(__DIR__);

// 1. Configuration, classes Core, Modèles et Contrôleurs
require_once $rootDir . '/src/Core/config.php';
require_once $rootDir . '/src/Core/helpers.php';
require_once $rootDir . '/src/Core/Database.php';
require_once $rootDir . '/src/Core/PasswordPolicy.php';
require_once $rootDir . '/src/Core/View.php';
require_once $rootDir . '/src/Core/Router.php';
require_once $rootDir . '/src/Core/Csrf.php';
require_once $rootDir . '/src/Models/AuditLog.php';
require_once $rootDir . '/src/Models/LoginThrottle.php';
require_once $rootDir . '/src/Models/User.php';
require_once $rootDir . '/src/Models/Department.php';
require_once $rootDir . '/src/Models/Staff.php';
require_once $rootDir . '/src/Models/Attendance.php';
require_once $rootDir . '/src/Models/LeaveRequest.php';
require_once $rootDir . '/src/Models/Task.php';
require_once $rootDir . '/src/Models/Subject.php';
require_once $rootDir . '/src/Models/TeachingAssignment.php';
require_once $rootDir . '/src/Models/Timetable.php';
require_once $rootDir . '/src/Models/LessonPlan.php';
require_once $rootDir . '/src/Models/Notification.php';
require_once $rootDir . '/src/Models/Setting.php';
require_once $rootDir . '/src/Models/Report.php';
require_once $rootDir . '/src/Core/Auth.php';
require_once $rootDir . '/src/Controllers/AuthController.php';
require_once $rootDir . '/src/Controllers/UserController.php';
require_once $rootDir . '/src/Controllers/AuditController.php';
require_once $rootDir . '/src/Controllers/DepartmentController.php';
require_once $rootDir . '/src/Controllers/StaffController.php';
require_once $rootDir . '/src/Controllers/AttendanceController.php';
require_once $rootDir . '/src/Controllers/LeaveController.php';
require_once $rootDir . '/src/Controllers/TaskController.php';
require_once $rootDir . '/src/Controllers/SubjectController.php';
require_once $rootDir . '/src/Controllers/AssignmentController.php';
require_once $rootDir . '/src/Controllers/TimetableController.php';
require_once $rootDir . '/src/Controllers/LessonPlanController.php';
require_once $rootDir . '/src/Controllers/NotificationController.php';
require_once $rootDir . '/src/Controllers/DashboardController.php';
require_once $rootDir . '/src/Controllers/ReportController.php';
require_once $rootDir . '/src/Controllers/SettingController.php';

// 2. En-têtes de sécurité HTTP
header_remove('X-Powered-By');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');
header('Referrer-Policy: same-origin');
header("Content-Security-Policy: default-src 'self'; script-src 'none'; object-src 'none'; style-src 'self' 'unsafe-inline'; form-action 'self'; frame-ancestors 'self'; base-uri 'none'");
if ((string) config('app.env', 'production') === 'production') {
    header('Strict-Transport-Security: max-age=31536000');
}

// 3. Gestion globale des exceptions non interceptées
set_exception_handler(static function (Throwable $exception): void {
    error_log('[UnhandledException] ' . $exception->getMessage());

    if (Database::isIntegrityConflict($exception)) {
        http_response_code(409);
        echo View::render('errors/500', [
            'title' => 'Enregistrement déjà effectué',
            'message' => 'Une autre demande vient d’enregistrer ou de modifier le même élément. Rien n’a été ajouté en double. Revenez à la liste pour vérifier.',
        ]);
        return;
    }

    http_response_code(500);

    $isProduction = (string) config('app.env', 'production') === 'production';
    $detail = $isProduction ? '' : $exception->getMessage();

    echo View::render('errors/500', [
        'title' => 'Erreur interne',
        'message' => 'Une erreur inattendue s’est produite. Veuillez réessayer plus tard.',
        'detail' => $detail,
    ]);
});

// 4. Route technique publique de santé (Railway Healthcheck) : sans session ni détail hors du mode local
if (parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH) === '/health'
    && in_array($_SERVER['REQUEST_METHOD'] ?? 'GET', ['GET', 'HEAD'], true)) {
    $dbCheck = Database::checkHealth();
    $payload = ['status' => $dbCheck['ok'] ? 'ok' : 'error'];
    if (config('app.env') === 'local') {
        $payload += ['timezone' => (string) config('app.timezone'), 'timestamp' => date(DATE_ATOM), 'database' => $dbCheck];
    }
    json_response($payload, $dbCheck['ok'] ? 200 : 503);
}

// 5. Paramètres illisibles (encodage, octet nul, liste inattendue) : refus avant tout traitement
if (!is_valid_input($_GET) || !is_valid_input($_POST, ['entries'])) {
    http_response_code(400);
    echo View::render('errors/500', [
        'title' => 'Requête invalide',
        'message' => 'Les données envoyées sont illisibles. Revenez à la page précédente et recommencez la saisie.',
    ]);
    exit;
}

// 6. Démarrage de session sécurisée
start_secure_session();

// 7. Enregistrement des routes (Prompts 1 à 16)
$router = new Router();
$authController = new AuthController();
$userController = new UserController();
$auditController = new AuditController();
$departmentController = new DepartmentController();
$staffController = new StaffController();
$attendanceController = new AttendanceController();
$leaveController = new LeaveController();
$taskController = new TaskController();
$subjectController = new SubjectController();
$assignmentController = new AssignmentController();
$timetableController = new TimetableController();
$lessonPlanController = new LessonPlanController();
$notificationController = new NotificationController();
$dashboardController = new DashboardController();
$reportController = new ReportController();
$settingController = new SettingController();

// Authentification publique (EF-01, EF-02)
$router->get('/login', static fn () => $authController->showLogin());
$router->post('/login', static fn () => $authController->login());
$router->post('/logout', static fn () => $authController->logout());

// Changement de mot de passe (EF-05, autorisé même si must_change_password = 1)
$router->get('/password', static fn () => $authController->showPasswordForm());
$router->post('/password', static fn () => $authController->changePassword());

// Profil personnel (EF-07)
$router->get('/profile', static fn () => $authController->showProfile());
$router->post('/profile', static fn () => $authController->updateProfile());

// Tableau de bord selon le rôle (EF-30)
$router->get('/', static fn () => $dashboardController->index());
$router->get('/presentation', static fn () => $dashboardController->presentation());

// Notifications de l'utilisateur connecté (EF-29)
$router->get('/notifications', static fn () => $notificationController->index());
$router->post('/notifications/open', static fn () => $notificationController->open());
$router->post('/notifications/read-all', static fn () => $notificationController->markAllRead());

// Gestion des comptes et rôles — ADMIN uniquement (EF-04, EF-06, ENF-05)
$router->get('/users', static fn () => $userController->index());
$router->get('/users/create', static fn () => $userController->createForm());
$router->post('/users/create', static fn () => $userController->store());
$router->get('/users/edit', static fn () => $userController->editForm());
$router->post('/users/edit', static fn () => $userController->update());
$router->post('/users/toggle', static fn () => $userController->toggleStatus());
$router->get('/users/reset-password', static fn () => $userController->resetPasswordForm());
$router->post('/users/reset-password', static fn () => $userController->resetPassword());

// Journal d'audit en lecture seule — ADMIN uniquement (EF-34)
$router->get('/audit', static fn () => $auditController->index());

// Paramètres de l'établissement — ADMIN uniquement (EF-33)
$router->get('/settings', static fn () => $settingController->index());
$router->post('/settings', static fn () => $settingController->save());

// Rapports selon le rôle, version imprimable et export CSV (EF-31, EF-32)
$router->get('/reports', static fn () => $reportController->index());
$router->get('/reports/print', static fn () => $reportController->printView());
$router->get('/reports/export', static fn () => $reportController->export());

// Départements — ADMIN gère, les autres rôles consultent (EF-08)
$router->get('/departments', static fn () => $departmentController->index());
$router->get('/departments/create', static fn () => $departmentController->createForm());
$router->post('/departments/create', static fn () => $departmentController->store());
$router->get('/departments/edit', static fn () => $departmentController->editForm());
$router->post('/departments/edit', static fn () => $departmentController->update());
$router->post('/departments/delete', static fn () => $departmentController->delete());

// Dossiers du personnel — ADMIN & ADMINISTRATIF gèrent, PÉDAGOGIQUE/COORDINATEUR voient leur dossier (EF-09 à EF-11)
$router->get('/staff', static fn () => $staffController->index());
$router->get('/staff/show', static fn () => $staffController->show());
$router->get('/staff/create', static fn () => $staffController->createForm());
$router->post('/staff/create', static fn () => $staffController->store());
$router->get('/staff/edit', static fn () => $staffController->editForm());
$router->post('/staff/edit', static fn () => $staffController->update());
$router->post('/staff/archive', static fn () => $staffController->toggleArchive());

// Présences quotidiennes — ADMIN & ADMINISTRATIF saisissent en transaction, PÉDAGOGIQUE/COORDINATEUR voient leur historique (EF-12, EF-13)
$router->get('/attendance', static fn () => $attendanceController->index());
$router->post('/attendance/save', static fn () => $attendanceController->saveBatch());
$router->get('/attendance/history', static fn () => $attendanceController->history());

// Demandes de congé — Tous demandent/annulent en attente ; ADMIN & ADMINISTRATIF décident (jamais leur propre demande) (EF-14 à EF-16)
$router->get('/leaves', static fn () => $leaveController->index());
$router->get('/leaves/create', static fn () => $leaveController->createForm());
$router->post('/leaves/create', static fn () => $leaveController->store());
$router->post('/leaves/decide', static fn () => $leaveController->decide());
$router->post('/leaves/cancel', static fn () => $leaveController->cancel());

// Suivi des tâches — Cycle section 3.4, historique horodaté et retards (EF-17 à EF-22)
$router->get('/tasks', static fn () => $taskController->index());
$router->get('/tasks/show', static fn () => $taskController->show());
$router->get('/tasks/create', static fn () => $taskController->createForm());
$router->post('/tasks/create', static fn () => $taskController->store());
$router->post('/tasks/status', static fn () => $taskController->updateStatus());

// Matières par département — ADMIN et COORDINATEUR gèrent, autres rôles consultent (EF-23)
$router->get('/subjects', static fn () => $subjectController->index());
$router->get('/subjects/create', static fn () => $subjectController->createForm());
$router->post('/subjects/create', static fn () => $subjectController->store());
$router->get('/subjects/edit', static fn () => $subjectController->editForm());
$router->post('/subjects/edit', static fn () => $subjectController->update());
$router->post('/subjects/delete', static fn () => $subjectController->delete());

// Affectations d'enseignement — ADMIN et COORDINATEUR gèrent, autres rôles consultent (EF-24)
$router->get('/assignments', static fn () => $assignmentController->index());
$router->get('/assignments/create', static fn () => $assignmentController->createForm());
$router->post('/assignments/create', static fn () => $assignmentController->store());
$router->post('/assignments/delete', static fn () => $assignmentController->delete());

// Emplois du temps — Détection de conflits section 5, vues hebdomadaires et impression (EF-25, EF-26)
$router->get('/timetables', static fn () => $timetableController->index());
$router->get('/timetables/print', static fn () => $timetableController->printView());
$router->get('/timetables/create', static fn () => $timetableController->createForm());
$router->post('/timetables/create', static fn () => $timetableController->store());
$router->get('/timetables/edit', static fn () => $timetableController->editForm());
$router->post('/timetables/edit', static fn () => $timetableController->update());
$router->post('/timetables/delete', static fn () => $timetableController->delete());

// Plans de cours — Brouillon, soumission, validation ou renvoi commenté (EF-27, EF-28)
$router->get('/lesson-plans', static fn () => $lessonPlanController->index());
$router->get('/lesson-plans/show', static fn () => $lessonPlanController->show());
$router->get('/lesson-plans/create', static fn () => $lessonPlanController->createForm());
$router->post('/lesson-plans/create', static fn () => $lessonPlanController->store());
$router->get('/lesson-plans/edit', static fn () => $lessonPlanController->editForm());
$router->post('/lesson-plans/edit', static fn () => $lessonPlanController->update());
$router->post('/lesson-plans/submit', static fn () => $lessonPlanController->submit());
$router->post('/lesson-plans/review', static fn () => $lessonPlanController->review());

// 8. Exécution de la requête
$requestMethod = (string) ($_SERVER['REQUEST_METHOD'] ?? 'GET');
$requestUri = (string) ($_SERVER['REQUEST_URI'] ?? '/');

$router->dispatch($requestMethod, $requestUri);
