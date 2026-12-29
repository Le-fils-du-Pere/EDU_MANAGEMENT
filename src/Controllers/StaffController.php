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

/**
 * Gestion des dossiers du personnel (EF-09 à EF-11).
 * Matrice SRS : ADMIN et ADMINISTRATIF gèrent (G) ;
 * PEDAGOGIQUE et COORDINATEUR ne consultent que leur propre dossier (S/C).
 */
final class StaffController
{
    public function index(): void
    {
        $user = Auth::requireAccess('staff');
        $canManage = Auth::canRoleAccess((string) $user['role'], !empty($user['is_coordinator']), 'staff', true);

        // Un compte pédagogique ne voit que son propre dossier (S/C)
        if (!$canManage) {
            $ownStaffId = isset($user['staff_id']) ? (int) $user['staff_id'] : 0;
            $ownRecord = $ownStaffId > 0 ? Staff::findById($ownStaffId) : null;

            echo View::render(
                'staff/show',
                [
                    'title' => 'Mon dossier du personnel',
                    'user' => Auth::viewUser($user),
                    'record' => $ownRecord,
                    'canManage' => false,
                    'csrfToken' => Csrf::token(),
                    'flashes' => flash_get(),
                    'currentPath' => '/staff',
                ],
                'layout'
            );
            return;
        }

        $filters = [
            'q' => trim((string) ($_GET['q'] ?? '')),
            'department_id' => (int) ($_GET['department_id'] ?? 0),
            'status' => trim((string) ($_GET['status'] ?? '')),
        ];
        $page = max(1, (int) ($_GET['page'] ?? 1));
        $result = Staff::listPaginated($filters, $page);

        echo View::render(
            'staff/index',
            [
                'title' => 'Dossiers du personnel',
                'user' => Auth::viewUser($user),
                'canManage' => true,
                'rows' => $result['rows'],
                'total' => $result['total'],
                'page' => $result['page'],
                'pages' => $result['pages'],
                'filters' => $filters,
                'departments' => Department::options(),
                'csrfToken' => Csrf::token(),
                'flashes' => flash_get(),
                'currentPath' => '/staff',
            ],
            'layout'
        );
    }

    public function show(): void
    {
        $user = Auth::requireAccess('staff');
        $canManage = Auth::canRoleAccess((string) $user['role'], !empty($user['is_coordinator']), 'staff', true);
        $staffId = (int) ($_GET['id'] ?? 0);

        if (!$canManage && $staffId !== (int) ($user['staff_id'] ?? 0)) {
            Auth::forbidden('Vous ne pouvez consulter que votre propre dossier du personnel.');
        }

        $record = $staffId > 0 ? Staff::findById($staffId) : null;
        if ($record === null) {
            http_response_code(404);
            echo View::render('errors/404', [
                'title' => 'Dossier introuvable',
                'message' => 'Le dossier du personnel demandé n’existe pas.',
            ]);
            return;
        }

        echo View::render(
            'staff/show',
            [
                'title' => (string) $record['name'],
                'user' => Auth::viewUser($user),
                'record' => $record,
                'canManage' => $canManage,
                'csrfToken' => Csrf::token(),
                'flashes' => flash_get(),
                'currentPath' => '/staff',
            ],
            'layout'
        );
    }

    public function createForm(): void
    {
        $manager = Auth::requireAccess('staff', true);
        $isAdmin = strtoupper((string) $manager['role']) === 'ADMIN';

        echo View::render(
            'staff/form',
            [
                'title' => 'Nouveau dossier du personnel',
                'user' => Auth::viewUser($manager),
                'record' => null,
                'departments' => Department::options(),
                'canLinkUser' => $isAdmin,
                'availableUsers' => $isAdmin ? Staff::availableUsers(0) : [],
                'csrfToken' => Csrf::token(),
                'flashes' => flash_get(),
                'currentPath' => '/staff',
            ],
            'layout'
        );
    }

    public function store(): void
    {
        Csrf::requireValid();
        $manager = Auth::requireAccess('staff', true);
        $isAdmin = strtoupper((string) $manager['role']) === 'ADMIN';

        $data = $this->readPostFields();
        $errors = Staff::validateFields($data);

        if ($errors === [] && Department::findById($data['department_id']) === null) {
            $errors[] = 'Le département sélectionné est introuvable.';
        }

        if ($errors === [] && Staff::emailExists($data['email'], 0)) {
            $errors[] = 'Cette adresse e-mail est déjà utilisée par un autre dossier.';
        }

        if ($errors !== []) {
            foreach ($errors as $error) {
                flash_set('error', $error);
            }
            redirect('/staff/create');
        }

        $rawUserId = trim((string) ($_POST['user_id'] ?? ''));
        $linkUserId = $isAdmin && ctype_digit($rawUserId) && (int) $rawUserId > 0 ? (int) $rawUserId : null;
        if ($data['status'] === 'inactif' && $linkUserId === (int) $manager['user_id']) {
            flash_set('error', 'Vous ne pouvez pas lier votre propre compte à un dossier archivé.');
            redirect('/staff/create');
        }

        $newId = Database::audited(
            static fn () => Staff::create($data, (int) $manager['user_id'], $linkUserId),
            static fn (int $newId) => AuditLog::write(
                (int) $manager['user_id'],
                'staff_created',
                'staff',
                $newId,
                sprintf('Création du dossier %s (%s).', $data['name'], $data['email'])
            )
        );

        flash_set('success', 'Dossier du personnel enregistré.');
        redirect('/staff');
    }

    public function editForm(): void
    {
        $manager = Auth::requireAccess('staff', true);
        $isAdmin = strtoupper((string) $manager['role']) === 'ADMIN';
        $staffId = (int) ($_GET['id'] ?? 0);
        $record = $staffId > 0 ? Staff::findById($staffId) : null;

        if ($record === null) {
            http_response_code(404);
            echo View::render('errors/404', [
                'title' => 'Dossier introuvable',
                'message' => 'Le dossier du personnel demandé n’existe pas.',
            ]);
            return;
        }

        echo View::render(
            'staff/form',
            [
                'title' => 'Modifier ' . (string) $record['name'],
                'user' => Auth::viewUser($manager),
                'record' => $record,
                'departments' => Department::options(),
                'canLinkUser' => $isAdmin,
                'availableUsers' => $isAdmin ? Staff::availableUsers($staffId) : [],
                'csrfToken' => Csrf::token(),
                'flashes' => flash_get(),
                'currentPath' => '/staff',
            ],
            'layout'
        );
    }

    public function update(): void
    {
        Csrf::requireValid();
        $manager = Auth::requireAccess('staff', true);
        $isAdmin = strtoupper((string) $manager['role']) === 'ADMIN';

        $staffId = (int) ($_POST['staff_id'] ?? 0);
        $existing = $staffId > 0 ? Staff::findById($staffId) : null;
        if ($existing === null) {
            flash_set('error', 'Dossier introuvable.');
            redirect('/staff');
        }

        $data = $this->readPostFields();
        $errors = Staff::validateFields($data);

        if ($errors === [] && Department::findById($data['department_id']) === null) {
            $errors[] = 'Le département sélectionné est introuvable.';
        }

        if ($errors === [] && Staff::emailExists($data['email'], $staffId)) {
            $errors[] = 'Cette adresse e-mail est déjà utilisée par un autre dossier.';
        }

        $rawUserId = trim((string) ($_POST['user_id'] ?? ''));
        $linkUserId = ctype_digit($rawUserId) && (int) $rawUserId > 0 ? (int) $rawUserId : null;
        if ($data['status'] === 'inactif') {
            $refusal = $this->archiveRefusal($manager, $existing);
            if ($refusal === null && $isAdmin && $linkUserId === (int) $manager['user_id']) {
                $refusal = 'Vous ne pouvez pas lier votre propre compte à un dossier archivé.';
            }
            if ($refusal !== null) {
                $errors[] = $refusal;
            }
        }

        if ($errors !== []) {
            foreach ($errors as $error) {
                flash_set('error', $error);
            }
            redirect('/staff/edit?id=' . $staffId);
        }

        Database::audited(
            static fn () => Staff::update($staffId, $data, (int) $manager['user_id'], $isAdmin, $linkUserId),
            static fn () => AuditLog::write(
                (int) $manager['user_id'],
                'staff_updated',
                'staff',
                $staffId,
                sprintf('Mise à jour du dossier %s (%s).', $data['name'], $data['status'])
            )
        );

        flash_set('success', 'Dossier du personnel mis à jour.');
        redirect('/staff/show?id=' . $staffId);
    }

    public function toggleArchive(): void
    {
        Csrf::requireValid();
        $manager = Auth::requireAccess('staff', true);

        $staffId = (int) ($_POST['staff_id'] ?? 0);
        $record = $staffId > 0 ? Staff::findById($staffId) : null;
        if ($record === null) {
            flash_set('error', 'Dossier introuvable.');
            redirect('/staff');
        }

        $nextStatus = (string) $record['status'] === 'actif' ? 'inactif' : 'actif';
        $refusal = $nextStatus === 'inactif' ? $this->archiveRefusal($manager, $record) : null;
        if ($refusal !== null) {
            flash_set('error', $refusal);
            redirect('/staff');
        }
        Database::audited(
            static fn () => Staff::setStatus($staffId, $nextStatus, (int) $manager['user_id']),
            static fn () => AuditLog::write(
                (int) $manager['user_id'],
                $nextStatus === 'inactif' ? 'staff_archived' : 'staff_restored',
                'staff',
                $staffId,
                sprintf('Dossier %s passé au statut %s (aucune suppression physique).', (string) $record['name'], $nextStatus)
            )
        );

        flash_set(
            'success',
            match (true) {
                $nextStatus === 'inactif' && $record['linked_user_id'] !== null => 'Dossier archivé et compte lié désactivé. L’historique est conservé.',
                $nextStatus === 'inactif' => 'Dossier archivé : son historique est intégralement conservé.',
                $record['linked_user_id'] !== null => 'Dossier réactivé. Le compte lié reste désactivé : un administrateur peut le réactiver dans « Comptes et rôles ».',
                default => 'Dossier réactivé.',
            }
        );
        redirect('/staff');
    }

    /**
     * @param array<string, mixed> $manager
     * @param array<string, mixed> $record
     */
    private function archiveRefusal(array $manager, array $record): ?string
    {
        return Staff::archiveRefusal(
            (string) $manager['role'],
            (int) $manager['user_id'],
            isset($record['linked_user_id']) ? (int) $record['linked_user_id'] : null,
            isset($record['linked_role']) ? (string) $record['linked_role'] : null
        );
    }

    /**
     * @return array{name: string, phone: string, email: string, address: string, position: string, department_id: int, status: string}
     */
    private function readPostFields(): array
    {
        $status = (string) ($_POST['status'] ?? 'actif');

        return [
            'name' => trim((string) ($_POST['name'] ?? '')),
            'phone' => trim((string) ($_POST['phone'] ?? '')),
            'email' => trim((string) ($_POST['email'] ?? '')),
            'address' => trim((string) ($_POST['address'] ?? '')),
            'position' => trim((string) ($_POST['position'] ?? '')),
            'department_id' => (int) ($_POST['department_id'] ?? 0),
            'status' => $status === 'inactif' ? 'inactif' : 'actif',
        ];
    }
}
