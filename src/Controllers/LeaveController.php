<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Csrf;
use App\Core\Database;
use App\Core\View;
use App\Models\AuditLog;
use App\Models\Department;
use App\Models\LeaveRequest;
use RuntimeException;

/**
 * Contrôleur des demandes de congé (EF-14 à EF-16).
 *
 * Matrice SRS :
 * - Demander et annuler sa propre demande en attente : tous les rôles (avec dossier personnel lié).
 * - Décider (approuver / refuser) : ADMIN et ADMINISTRATIF uniquement.
 * - Règle absolue : personne ne décide de sa propre demande de congé (refus HTTP 403).
 */
final class LeaveController
{
    public function index(): void
    {
        $user = Auth::requireAccess('leaves_request');
        $canDecide = Auth::canRoleAccess((string) $user['role'], !empty($user['is_coordinator']), 'leaves_decide', true);
        $ownStaffId = isset($user['staff_id']) ? (int) $user['staff_id'] : 0;

        $filters = [
            'status' => trim((string) ($_GET['status'] ?? '')),
            'department_id' => $canDecide ? (int) ($_GET['department_id'] ?? 0) : 0,
        ];
        $page = max(1, (int) ($_GET['page'] ?? 1));

        if ($canDecide) {
            $result = LeaveRequest::listPaginated($filters, $page, null);
        } elseif ($ownStaffId > 0) {
            $result = LeaveRequest::listPaginated($filters, $page, $ownStaffId);
        } else {
            $result = ['rows' => [], 'total' => 0, 'page' => 1, 'pages' => 1];
        }

        echo View::render(
            'leaves/index',
            [
                'title' => $canDecide ? 'Demandes de congé' : 'Mes congés',
                'user' => Auth::viewUser($user),
                'canDecide' => $canDecide,
                'ownStaffId' => $ownStaffId,
                'rows' => $result['rows'],
                'total' => $result['total'],
                'page' => $result['page'],
                'pages' => $result['pages'],
                'filters' => $filters,
                'departments' => $canDecide ? Department::options() : [],
                'statusLabels' => LeaveRequest::STATUS_LABELS,
                'csrfToken' => Csrf::token(),
                'flashes' => flash_get(),
                'currentPath' => '/leaves',
            ],
            'layout'
        );
    }

    public function createForm(): void
    {
        $user = Auth::requireAccess('leaves_request');
        $ownStaffId = isset($user['staff_id']) ? (int) $user['staff_id'] : 0;

        if ($ownStaffId <= 0) {
            flash_set('warning', 'Votre compte n’est encore rattaché à aucun dossier du personnel. Contactez l’administrateur.');
            redirect('/leaves');
        }

        echo View::render(
            'leaves/form',
            [
                'title' => 'Nouvelle demande de congé',
                'user' => Auth::viewUser($user),
                'csrfToken' => Csrf::token(),
                'flashes' => flash_get(),
                'currentPath' => '/leaves',
            ],
            'layout'
        );
    }

    public function store(): void
    {
        Csrf::requireValid();
        $user = Auth::requireAccess('leaves_request');
        $ownStaffId = isset($user['staff_id']) ? (int) $user['staff_id'] : 0;

        if ($ownStaffId <= 0) {
            flash_set('error', 'Impossible de déposer un congé sans dossier personnel rattaché à votre compte.');
            redirect('/leaves');
        }

        $startDate = trim((string) ($_POST['start_date'] ?? ''));
        $endDate = trim((string) ($_POST['end_date'] ?? ''));
        $reason = trim((string) ($_POST['reason'] ?? ''));

        $errors = LeaveRequest::validateRequest($startDate, $endDate, $reason);

        $leaveId = $errors === [] ? Database::audited(
            static fn () => LeaveRequest::createIfFree($ownStaffId, $startDate, $endDate, $reason) ?? false,
            static fn (int $leaveId) => AuditLog::write(
                (int) $user['user_id'],
                'leave_requested',
                'leave_requests',
                $leaveId,
                sprintf('Demande de congé du %s au %s.', $startDate, $endDate)
            )
        ) : false;
        if ($errors === [] && $leaveId === false) {
            $errors[] = 'Cette période chevauche une autre demande de congé en attente ou déjà approuvée.';
        }

        if ($errors !== []) {
            foreach ($errors as $error) {
                flash_set('error', $error);
            }
            redirect('/leaves/create');
        }

        flash_set('success', 'Votre demande de congé a été enregistrée et transmise pour décision.');
        redirect('/leaves');
    }

    public function decide(): void
    {
        Csrf::requireValid();
        $manager = Auth::requireAccess('leaves_decide', true);

        $leaveId = (int) ($_POST['leave_id'] ?? 0);
        $decision = trim((string) ($_POST['decision'] ?? ''));

        if (!in_array($decision, ['approuve', 'refuse'], true)) {
            flash_set('error', 'Décision invalide.');
            redirect('/leaves');
        }

        $request = $leaveId > 0 ? LeaveRequest::findById($leaveId) : null;
        if ($request === null) {
            flash_set('error', 'Demande de congé introuvable.');
            redirect('/leaves');
        }

        $actorStaffId = isset($manager['staff_id']) ? (int) $manager['staff_id'] : null;
        $requestStaffId = (int) $request['staff_id'];

        // Règle absolue SRS section 3 : personne ne décide de sa propre demande
        if ($actorStaffId !== null && $actorStaffId > 0 && $actorStaffId === $requestStaffId) {
            Auth::forbidden('Vous ne pouvez pas décider de votre propre demande de congé.');
        }

        if ((string) $request['status'] !== 'en_attente') {
            flash_set('error', 'Cette demande a déjà été traitée ou annulée.');
            redirect('/leaves');
        }

        try {
            $applicantUserId = isset($request['applicant_user_id']) ? (int) $request['applicant_user_id'] : null;
            Database::audited(
                static fn () => LeaveRequest::decideTransactional(
                    $leaveId,
                    $decision,
                    (int) $manager['user_id'],
                    $applicantUserId,
                    (string) $request['start_date'],
                    (string) $request['end_date']
                ),
                static fn () => AuditLog::write(
                    (int) $manager['user_id'],
                    $decision === 'approuve' ? 'leave_approved' : 'leave_refused',
                    'leave_requests',
                    $leaveId,
                    sprintf(
                        'Demande #%d (%s, du %s au %s) : %s.',
                        $leaveId,
                        (string) $request['staff_name'],
                        (string) $request['start_date'],
                        (string) $request['end_date'],
                        $decision
                    )
                )
            );
        } catch (RuntimeException $exception) {
            flash_set('error', public_error($exception));
            redirect('/leaves');
        }

        flash_set(
            'success',
            $decision === 'approuve'
                ? 'Demande approuvée et notification enregistrée.'
                : 'Demande refusée et notification enregistrée.'
        );
        redirect('/leaves');
    }

    public function cancel(): void
    {
        Csrf::requireValid();
        $user = Auth::requireAccess('leaves_request');

        $leaveId = (int) ($_POST['leave_id'] ?? 0);
        $ownStaffId = isset($user['staff_id']) ? (int) $user['staff_id'] : 0;

        $request = $leaveId > 0 ? LeaveRequest::findById($leaveId) : null;
        if ($request === null) {
            flash_set('error', 'Demande de congé introuvable.');
            redirect('/leaves');
        }

        if ($ownStaffId <= 0 || (int) $request['staff_id'] !== $ownStaffId) {
            Auth::forbidden('Vous ne pouvez annuler que vos propres demandes de congé.');
        }

        $cancelled = Database::audited(
            static fn () => LeaveRequest::cancelOwn($leaveId, $ownStaffId),
            static fn () => AuditLog::write(
                (int) $user['user_id'],
                'leave_cancelled',
                'leave_requests',
                $leaveId,
                sprintf('Annulation de la demande en attente du %s au %s.', (string) $request['start_date'], (string) $request['end_date'])
            )
        );
        if (!$cancelled) {
            flash_set('error', 'Impossible d’annuler cette demande : elle a déjà fait l’objet d’une décision.');
            redirect('/leaves');
        }

        flash_set('success', 'Votre demande de congé en attente a été annulée.');
        redirect('/leaves');
    }
}
