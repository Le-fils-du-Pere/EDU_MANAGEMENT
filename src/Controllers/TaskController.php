<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Csrf;
use App\Core\Database;
use App\Core\View;
use App\Models\AuditLog;
use App\Models\Department;
use App\Models\Staff;
use App\Models\Task;
use RuntimeException;

/**
 * Contrôleur du suivi des tâches (EF-17 à EF-22).
 * Applique la matrice RBAC section 3 du SRS et le tableau de transitions section 3.4.
 */
final class TaskController
{
    public function index(): void
    {
        $user = Auth::requireAccess('tasks');
        $actorStaffId = isset($user['staff_id']) ? (int) $user['staff_id'] : null;
        $actorDeptId = $this->departmentIdForStaff($actorStaffId);
        $role = (string) $user['role'];
        $isCoordinator = !empty($user['is_coordinator']);

        $filters = [
            'status' => trim((string) ($_GET['status'] ?? '')),
            'assigned_to' => (int) ($_GET['assigned_to'] ?? 0),
            'department_id' => (int) ($_GET['department_id'] ?? 0),
            'priority' => trim((string) ($_GET['priority'] ?? '')),
            'from' => trim((string) ($_GET['from'] ?? '')),
            'to' => trim((string) ($_GET['to'] ?? '')),
            'overdue' => !empty($_GET['overdue']),
        ];
        $page = max(1, (int) ($_GET['page'] ?? 1));

        $result = Task::listPaginated(
            $filters,
            $page,
            (int) $user['user_id'],
            $actorStaffId,
            $role,
            $isCoordinator,
            $actorDeptId
        );

        echo View::render(
            'tasks/index',
            [
                'title' => 'Suivi des tâches',
                'user' => Auth::viewUser($user),
                'canCreate' => Task::canCreate($role, $isCoordinator),
                'rows' => $result['rows'],
                'total' => $result['total'],
                'page' => $result['page'],
                'pages' => $result['pages'],
                'filters' => $filters,
                'departments' => Department::options(),
                'staffOptions' => Task::canCreate($role, $isCoordinator) ? Task::staffOptions() : [],
                'statusLabels' => Task::STATUS_LABELS,
                'priorityLabels' => Task::PRIORITY_LABELS,
                'today' => date('Y-m-d'),
                'csrfToken' => Csrf::token(),
                'flashes' => flash_get(),
                'currentPath' => '/tasks',
            ],
            'layout'
        );
    }

    public function show(): void
    {
        $user = Auth::requireAccess('tasks');
        $taskId = (int) ($_GET['id'] ?? 0);
        $task = $taskId > 0 ? Task::findById($taskId) : null;

        if ($task === null) {
            http_response_code(404);
            echo View::render('errors/404', [
                'title' => 'Tâche introuvable',
                'message' => 'La tâche demandée n’existe pas.',
            ]);
            return;
        }

        $actorUserId = (int) $user['user_id'];
        $actorStaffId = isset($user['staff_id']) ? (int) $user['staff_id'] : null;
        $actorDeptId = $this->departmentIdForStaff($actorStaffId);
        $role = (string) $user['role'];
        $isCoordinator = !empty($user['is_coordinator']);

        if (!Task::canView($task, $actorUserId, $actorStaffId, $role, $isCoordinator, $actorDeptId)) {
            Auth::forbidden('Vous n’avez pas accès à cette tâche.');
        }

        $isAssignee = $actorStaffId !== null && $actorStaffId > 0 && (int) $task['assigned_to'] === $actorStaffId;
        $isCreator = (int) $task['created_by'] === $actorUserId;
        $isAdmin = strtoupper($role) === 'ADMIN';

        $transitions = Task::availableTransitions((string) $task['status'], $isAssignee, $isCreator, $isAdmin);
        // Le formulaire permet aussi de commenter ; l'avancement n'est modifiable que sur une tâche ouverte.
        $canComment = $isAssignee || $isCreator || $isAdmin;
        $canEditProgress = ($isAssignee || $isAdmin) && in_array((string) $task['status'], ['a_faire', 'en_cours'], true);

        echo View::render(
            'tasks/show',
            [
                'title' => (string) $task['title'],
                'user' => Auth::viewUser($user),
                'task' => $task,
                'updates' => Task::updatesForTask($taskId),
                'transitions' => $transitions,
                'canComment' => $canComment,
                'canEditProgress' => $canEditProgress,
                'isOverdue' => Task::isOverdue((string) $task['due_date'], (string) $task['status']),
                'statusLabels' => Task::STATUS_LABELS,
                'priorityLabels' => Task::PRIORITY_LABELS,
                'csrfToken' => Csrf::token(),
                'flashes' => flash_get(),
                'currentPath' => '/tasks',
            ],
            'layout'
        );
    }

    public function createForm(): void
    {
        $user = Auth::requireAccess('tasks');
        $role = (string) $user['role'];
        $isCoordinator = !empty($user['is_coordinator']);

        if (!Task::canCreate($role, $isCoordinator)) {
            Auth::forbidden('Votre rôle ne permet pas de créer de nouvelles tâches.');
        }

        $scopeDeptId = $isCoordinator && strtoupper($role) === 'PEDAGOGIQUE'
            ? (int) $this->departmentIdForStaff(isset($user['staff_id']) ? (int) $user['staff_id'] : null)
            : null;
        $inScope = static fn (array $row): bool => $scopeDeptId === null || (int) $row['department_id'] === $scopeDeptId;

        echo View::render(
            'tasks/form',
            [
                'title' => 'Nouvelle tâche',
                'user' => Auth::viewUser($user),
                'departments' => array_values(array_filter(Department::options(), $inScope)),
                'staffOptions' => array_values(array_filter(Task::staffOptions(), $inScope)),
                'priorityLabels' => Task::PRIORITY_LABELS,
                'csrfToken' => Csrf::token(),
                'flashes' => flash_get(),
                'currentPath' => '/tasks',
            ],
            'layout'
        );
    }

    public function store(): void
    {
        Csrf::requireValid();
        $user = Auth::requireAccess('tasks');
        $role = (string) $user['role'];
        $isCoordinator = !empty($user['is_coordinator']);

        if (!Task::canCreate($role, $isCoordinator)) {
            Auth::forbidden('Votre rôle ne permet pas de créer de nouvelles tâches.');
        }

        $data = [
            'title' => trim((string) ($_POST['title'] ?? '')),
            'description' => trim((string) ($_POST['description'] ?? '')),
            'assigned_to' => (int) ($_POST['assigned_to'] ?? 0),
            'department_id' => (int) ($_POST['department_id'] ?? 0),
            'priority' => trim((string) ($_POST['priority'] ?? 'normale')),
            'due_date' => trim((string) ($_POST['due_date'] ?? '')),
        ];

        $errors = Task::validateCreate($data);

        $assignee = $data['assigned_to'] > 0 ? Staff::findById($data['assigned_to']) : null;
        if ($errors === [] && ($assignee === null || (string) $assignee['status'] !== 'actif')) {
            $errors[] = 'Le responsable sélectionné est introuvable ou archivé.';
        }

        $actorDeptId = $this->departmentIdForStaff(isset($user['staff_id']) ? (int) $user['staff_id'] : null);
        if ($errors === [] && !Task::canAssign($role, $isCoordinator, $actorDeptId, (int) $assignee['department_id'])) {
            $errors[] = 'Vous ne pouvez attribuer une tâche qu’au personnel de votre département.';
        }
        if ($errors === [] && strtoupper($role) === 'PEDAGOGIQUE') {
            $data['department_id'] = (int) $actorDeptId;
        }

        if ($errors === [] && $data['department_id'] > 0 && Department::findById($data['department_id']) === null) {
            $errors[] = 'Le département sélectionné est introuvable.';
        }

        if ($errors !== []) {
            foreach ($errors as $error) {
                flash_set('error', $error);
            }
            redirect('/tasks/create');
        }

        $assigneeUserId = isset($assignee['linked_user_id']) ? (int) $assignee['linked_user_id'] : null;
        $taskId = Database::audited(
            static fn () => Task::createTransactional($data, (int) $user['user_id'], $assigneeUserId),
            static fn (int $taskId) => AuditLog::write(
                (int) $user['user_id'],
                'task_created',
                'tasks',
                $taskId,
                sprintf('Création de la tâche « %s » attribuée au dossier #%d.', $data['title'], $data['assigned_to'])
            )
        );

        flash_set('success', 'Tâche créée et attribuée avec succès.');
        redirect('/tasks/show?id=' . $taskId);
    }

    public function updateStatus(): void
    {
        Csrf::requireValid();
        $user = Auth::requireAccess('tasks');

        $taskId = (int) ($_POST['task_id'] ?? 0);
        $task = $taskId > 0 ? Task::findById($taskId) : null;
        if ($task === null) {
            flash_set('error', 'Tâche introuvable.');
            redirect('/tasks');
        }

        $actorUserId = (int) $user['user_id'];
        $actorStaffId = isset($user['staff_id']) ? (int) $user['staff_id'] : null;
        $actorDeptId = $this->departmentIdForStaff($actorStaffId);
        $role = (string) $user['role'];
        $isCoordinator = !empty($user['is_coordinator']);

        if (!Task::canView($task, $actorUserId, $actorStaffId, $role, $isCoordinator, $actorDeptId)) {
            Auth::forbidden('Vous n’avez pas accès à cette tâche.');
        }

        $oldStatus = (string) $task['status'];
        $newStatus = trim((string) ($_POST['new_status'] ?? $oldStatus));
        $comment = trim((string) ($_POST['comment'] ?? ''));
        $rawProgress = $_POST['progress'] ?? (string) $task['progress'];
        $progress = is_numeric($rawProgress) ? max(0, min(100, (int) $rawProgress)) : (int) $task['progress'];

        $isAssignee = $actorStaffId !== null && $actorStaffId > 0 && (int) $task['assigned_to'] === $actorStaffId;
        $isCreator = (int) $task['created_by'] === $actorUserId;
        $isAdmin = strtoupper($role) === 'ADMIN';

        if (mb_strlen($comment, 'UTF-8') > Task::MAX_TEXT_LENGTH) {
            flash_set('error', 'Le commentaire ne doit pas dépasser 5000 caractères.');
            redirect('/tasks/show?id=' . $taskId);
        }
        $progress = Task::resolveProgress(
            $oldStatus,
            $newStatus,
            (int) $task['progress'],
            $progress,
            $isAssignee || $isAdmin
        );

        // Mise à jour simple d'avancement ou commentaire sans changement de statut
        if ($newStatus === $oldStatus) {
            if (!$isAssignee && !$isCreator && !$isAdmin) {
                Auth::forbidden('Seuls le responsable, le créateur ou un administrateur peuvent commenter cette tâche.');
            }
            if ($comment === '' && $progress === (int) $task['progress']) {
                flash_set('warning', 'Aucune modification détectée.');
                redirect('/tasks/show?id=' . $taskId);
            }
        } else {
            $check = Task::evaluateTransition($oldStatus, $newStatus, $isAssignee, $isCreator, $isAdmin, $comment);
            if (!$check['allowed']) {
                flash_set('error', $check['reason'] ?? 'Transition interdite.');
                redirect('/tasks/show?id=' . $taskId);
            }
        }

        // Le responsable et le créateur sont prévenus, sauf l'auteur de la modification (EF-29)
        $notifyUserIds = Task::notificationRecipients(
            $actorUserId,
            (int) $task['created_by'],
            isset($task['assignee_user_id']) ? (int) $task['assignee_user_id'] : null
        );
        $notifyMsg = Task::updateMessage(
            (string) $task['title'],
            $oldStatus,
            $newStatus,
            (int) $task['progress'],
            $progress
        );

        try {
            Database::audited(
                static fn () => Task::applyUpdateTransactional(
                    $taskId,
                    $actorUserId,
                    $oldStatus,
                    $newStatus,
                    $progress,
                    $comment,
                    $notifyUserIds,
                    $notifyMsg
                ),
                static fn () => AuditLog::write(
                    $actorUserId,
                    $newStatus !== $oldStatus ? 'task_status_changed' : 'task_updated',
                    'tasks',
                    $taskId,
                    sprintf('Tâche #%d : %s -> %s (%d%%).', $taskId, $oldStatus, $newStatus, $progress)
                )
            );
        } catch (RuntimeException $exception) {
            flash_set('error', public_error($exception));
            redirect('/tasks/show?id=' . $taskId);
        }

        flash_set('success', 'Tâche mise à jour et enregistrée dans l’historique.');
        redirect('/tasks/show?id=' . $taskId);
    }

    private function departmentIdForStaff(?int $staffId): ?int
    {
        if ($staffId === null || $staffId <= 0) {
            return null;
        }
        $record = Staff::findById($staffId);
        return $record !== null ? (int) $record['department_id'] : null;
    }
}
