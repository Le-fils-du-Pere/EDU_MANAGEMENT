<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Csrf;
use App\Core\View;
use App\Models\Attendance;
use App\Models\Department;
use App\Models\Staff;
use RuntimeException;

/**
 * Contrôleur des présences quotidiennes (EF-12, EF-13).
 *
 * Matrice SRS :
 * - ADMIN et ADMINISTRATIF : saisie groupée par date et département, correction et consultation globale.
 * - Un ADMINISTRATIF ne saisit ni ne corrige sa propre présence ; seul l'ADMIN le peut.
 * - PEDAGOGIQUE et COORDINATEUR : consultation de leur propre historique uniquement (S/C).
 */
final class AttendanceController
{
    public function index(): void
    {
        $user = Auth::requireAccess('attendance');
        $canManage = Auth::canRoleAccess((string) $user['role'], !empty($user['is_coordinator']), 'attendance', true);

        if (!$canManage) {
            $this->renderOwnHistory($user);
            return;
        }

        $today = date('Y-m-d');
        $selectedDate = trim((string) ($_GET['date'] ?? $today));
        if (Attendance::validateDate($selectedDate, $today) !== []) {
            $selectedDate = $today;
        }

        $departments = Department::options();
        $selectedDeptId = (int) ($_GET['department_id'] ?? 0);
        if ($selectedDeptId <= 0 && $departments !== []) {
            $selectedDeptId = (int) $departments[0]['department_id'];
        }

        $sheetRows = $selectedDeptId > 0
            ? Attendance::sheetForDateAndDepartment($selectedDate, $selectedDeptId)
            : [];

        echo View::render(
            'attendance/index',
            [
                'title' => 'Présences quotidiennes',
                'user' => Auth::viewUser($user),
                'selectedDate' => $selectedDate,
                'today' => $today,
                'selectedDeptId' => $selectedDeptId,
                'departments' => $departments,
                'rows' => $sheetRows,
                'lockedStaffId' => $this->lockedStaffId($user),
                'statusLabels' => Attendance::STATUS_LABELS,
                'csrfToken' => Csrf::token(),
                'flashes' => flash_get(),
                'currentPath' => '/attendance',
            ],
            'layout'
        );
    }

    public function saveBatch(): void
    {
        Csrf::requireValid();
        $manager = Auth::requireAccess('attendance', true);

        $date = trim((string) ($_POST['date'] ?? ''));
        $departmentId = (int) ($_POST['department_id'] ?? 0);
        $rawEntries = is_array($_POST['entries'] ?? null) ? $_POST['entries'] : [];

        $errors = Attendance::validateDate($date);
        if ($departmentId <= 0 || Department::findById($departmentId) === null) {
            $errors[] = 'Le département sélectionné est introuvable.';
        }

        // Une ligne interdite fait refuser tout l'envoi : le formulaire ne la propose pas.
        $lockedStaffId = $this->lockedStaffId($manager);
        if ($lockedStaffId !== null && in_array($lockedStaffId, array_map('intval', array_keys($rawEntries)), true)) {
            $errors[] = 'Vous ne pouvez pas saisir votre propre présence. Aucune ligne n’a été enregistrée.';
        }

        $validation = Attendance::validateBatchEntries($rawEntries);
        $errors = array_merge($errors, $validation['errors']);

        if ($errors !== []) {
            foreach ($errors as $error) {
                flash_set('error', $error);
            }
            $backDate = Attendance::validateDate($date) === [] ? $date : date('Y-m-d');
            redirect('/attendance?date=' . rawurlencode($backDate) . ($departmentId > 0 ? '&department_id=' . $departmentId : ''));
        }

        try {
            $result = Attendance::saveBatchTransactional(
                $date,
                $departmentId,
                $validation['clean'],
                (int) $manager['user_id']
            );
        } catch (RuntimeException $exception) {
            error_log('[AttendanceSave] ' . $exception->getMessage());
            flash_set('error', 'Une erreur est survenue lors de l’enregistrement groupé. Aucune ligne n’a été modifiée.');
            redirect('/attendance?date=' . rawurlencode($date) . '&department_id=' . $departmentId);
        }

        flash_set(
            'success',
            sprintf(
                'Présences enregistrées pour le %s : %d création(s), %d correction(s), %d inchangée(s).',
                $date,
                $result['created'],
                $result['updated'],
                $result['unchanged']
            )
        );
        redirect('/attendance?date=' . rawurlencode($date) . '&department_id=' . $departmentId);
    }

    public function history(): void
    {
        $user = Auth::requireAccess('attendance');
        $canManage = Auth::canRoleAccess((string) $user['role'], !empty($user['is_coordinator']), 'attendance', true);

        if (!$canManage) {
            $requestedStaffId = (int) ($_GET['staff_id'] ?? 0);
            $ownStaffId = (int) ($user['staff_id'] ?? 0);
            if ($requestedStaffId > 0 && $requestedStaffId !== $ownStaffId) {
                Auth::forbidden('Vous ne pouvez consulter que votre propre historique de présences.');
            }
            $this->renderOwnHistory($user);
            return;
        }

        $filters = [
            'staff_id' => (int) ($_GET['staff_id'] ?? 0),
            'department_id' => (int) ($_GET['department_id'] ?? 0),
            'status' => trim((string) ($_GET['status'] ?? '')),
            'from' => trim((string) ($_GET['from'] ?? '')),
            'to' => trim((string) ($_GET['to'] ?? '')),
        ];
        $page = max(1, (int) ($_GET['page'] ?? 1));
        $result = Attendance::listPaginated($filters, $page);

        $subjectName = null;
        if ($filters['staff_id'] > 0) {
            $staff = Staff::findById($filters['staff_id']);
            $subjectName = $staff !== null ? (string) $staff['name'] : null;
        }

        echo View::render(
            'attendance/history',
            [
                'title' => $subjectName !== null ? 'Historique — ' . $subjectName : 'Historique des présences',
                'user' => Auth::viewUser($user),
                'canManage' => true,
                'hasLinkedStaff' => true,
                'rows' => $result['rows'],
                'total' => $result['total'],
                'page' => $result['page'],
                'pages' => $result['pages'],
                'filters' => $filters,
                'departments' => Department::options(),
                'statusLabels' => Attendance::STATUS_LABELS,
                'csrfToken' => Csrf::token(),
                'flashes' => flash_get(),
                'currentPath' => '/attendance',
            ],
            'layout'
        );
    }

    /**
     * @param array<string, mixed> $user
     */
    private function lockedStaffId(array $user): ?int
    {
        return Attendance::selfEntryForbiddenId(
            (string) $user['role'],
            isset($user['staff_id']) ? (int) $user['staff_id'] : null
        );
    }

    /**
     * @param array<string, mixed> $user
     */
    private function renderOwnHistory(array $user): void
    {
        $ownStaffId = isset($user['staff_id']) ? (int) $user['staff_id'] : 0;
        $filters = [
            'status' => trim((string) ($_GET['status'] ?? '')),
            'from' => trim((string) ($_GET['from'] ?? '')),
            'to' => trim((string) ($_GET['to'] ?? '')),
        ];
        $page = max(1, (int) ($_GET['page'] ?? 1));

        $result = $ownStaffId > 0
            ? Attendance::listPaginated([...$filters, 'staff_id' => $ownStaffId], $page)
            : ['rows' => [], 'total' => 0, 'page' => 1, 'pages' => 1];

        echo View::render(
            'attendance/history',
            [
                'title' => 'Mes présences',
                'user' => Auth::viewUser($user),
                'canManage' => false,
                'hasLinkedStaff' => $ownStaffId > 0,
                'rows' => $result['rows'],
                'total' => $result['total'],
                'page' => $result['page'],
                'pages' => $result['pages'],
                'filters' => $filters,
                'departments' => [],
                'statusLabels' => Attendance::STATUS_LABELS,
                'csrfToken' => Csrf::token(),
                'flashes' => flash_get(),
                'currentPath' => '/attendance',
            ],
            'layout'
        );
    }
}
