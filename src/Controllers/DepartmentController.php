<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Csrf;
use App\Core\Database;
use App\Core\View;
use App\Models\AuditLog;
use App\Models\Department;

/**
 * Gestion des départements (EF-08).
 * Matrice SRS : ADMIN gère (G) ; les autres rôles consultent (C).
 */
final class DepartmentController
{
    public function index(): void
    {
        $user = Auth::requireAccess('departments');
        $canManage = Auth::canRoleAccess((string) $user['role'], !empty($user['is_coordinator']), 'departments', true);
        $search = trim((string) ($_GET['q'] ?? ''));

        echo View::render(
            'departments/index',
            [
                'title' => 'Départements',
                'user' => Auth::viewUser($user),
                'canManage' => $canManage,
                'search' => $search,
                'rows' => Department::allWithCounts($search),
                'csrfToken' => Csrf::token(),
                'flashes' => flash_get(),
                'currentPath' => '/departments',
            ],
            'layout'
        );
    }

    public function createForm(): void
    {
        $admin = Auth::requireAccess('departments', true);

        echo View::render(
            'departments/form',
            [
                'title' => 'Nouveau département',
                'user' => Auth::viewUser($admin),
                'department' => null,
                'csrfToken' => Csrf::token(),
                'flashes' => flash_get(),
                'currentPath' => '/departments',
            ],
            'layout'
        );
    }

    public function store(): void
    {
        Csrf::requireValid();
        $admin = Auth::requireAccess('departments', true);

        $name = trim((string) ($_POST['department_name'] ?? ''));
        $errors = Department::validateName($name);
        if ($errors === [] && Department::nameExists($name, 0)) {
            $errors[] = 'Un département portant ce nom existe déjà.';
        }

        if ($errors !== []) {
            foreach ($errors as $error) {
                flash_set('error', $error);
            }
            redirect('/departments/create');
        }

        $newId = Database::audited(
            static fn () => Department::create($name),
            static fn (int $newId) => AuditLog::write(
                (int) $admin['user_id'],
                'department_created',
                'departments',
                $newId,
                sprintf('Création du département « %s ».', $name)
            )
        );

        flash_set('success', 'Département créé.');
        redirect('/departments');
    }

    public function editForm(): void
    {
        $admin = Auth::requireAccess('departments', true);
        $deptId = (int) ($_GET['id'] ?? 0);
        $department = $deptId > 0 ? Department::findById($deptId) : null;

        if ($department === null) {
            http_response_code(404);
            echo View::render('errors/404', [
                'title' => 'Département introuvable',
                'message' => 'Le département demandé n’existe pas.',
            ]);
            return;
        }

        echo View::render(
            'departments/form',
            [
                'title' => 'Modifier le département',
                'user' => Auth::viewUser($admin),
                'department' => $department,
                'csrfToken' => Csrf::token(),
                'flashes' => flash_get(),
                'currentPath' => '/departments',
            ],
            'layout'
        );
    }

    public function update(): void
    {
        Csrf::requireValid();
        $admin = Auth::requireAccess('departments', true);

        $deptId = (int) ($_POST['department_id'] ?? 0);
        $department = $deptId > 0 ? Department::findById($deptId) : null;
        if ($department === null) {
            flash_set('error', 'Département introuvable.');
            redirect('/departments');
        }

        $name = trim((string) ($_POST['department_name'] ?? ''));
        $errors = Department::validateName($name);
        if ($errors === [] && Department::nameExists($name, $deptId)) {
            $errors[] = 'Un autre département porte déjà ce nom.';
        }

        if ($errors !== []) {
            foreach ($errors as $error) {
                flash_set('error', $error);
            }
            redirect('/departments/edit?id=' . $deptId);
        }

        Database::audited(
            static fn () => Department::update($deptId, $name),
            static fn () => AuditLog::write(
                (int) $admin['user_id'],
                'department_updated',
                'departments',
                $deptId,
                sprintf('Renommage « %s » → « %s ».', (string) $department['department_name'], $name)
            )
        );

        flash_set('success', 'Département mis à jour.');
        redirect('/departments');
    }

    public function delete(): void
    {
        Csrf::requireValid();
        $admin = Auth::requireAccess('departments', true);

        $deptId = (int) ($_POST['department_id'] ?? 0);
        $department = $deptId > 0 ? Department::findById($deptId) : null;
        if ($department === null) {
            flash_set('error', 'Département introuvable.');
            redirect('/departments');
        }

        $usage = Department::usageCounts($deptId);
        if ($usage['total'] > 0) {
            flash_set(
                'error',
                sprintf(
                    'Suppression refusée : ce département est utilisé (%d personnel, %d matière(s), %d tâche(s)).',
                    $usage['staff'],
                    $usage['subjects'],
                    $usage['tasks']
                )
            );
            redirect('/departments');
        }

        $deleted = Database::audited(
            static fn () => Department::deleteIfUnused($deptId),
            static fn () => AuditLog::write(
                (int) $admin['user_id'],
                'department_deleted',
                'departments',
                $deptId,
                sprintf('Suppression du département inutilisé « %s ».', (string) $department['department_name'])
            )
        );
        if (!$deleted) {
            flash_set('error', 'Suppression refusée : ce département vient d’être utilisé.');
            redirect('/departments');
        }

        flash_set('success', 'Département supprimé.');
        redirect('/departments');
    }
}
