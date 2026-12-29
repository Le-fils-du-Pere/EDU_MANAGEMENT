<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Csrf;
use App\Core\Database;
use App\Core\View;
use App\Models\AuditLog;
use App\Models\Department;
use App\Models\Subject;

/**
 * Gestion des matières par département (EF-23).
 * Matrice SRS : ADMIN et COORDINATEUR gèrent (G) ; ADMINISTRATIF et PÉDAGOGIQUE consultent (C).
 */
final class SubjectController
{
    public function index(): void
    {
        $user = Auth::requireAccess('subjects');
        $canManage = Auth::canRoleAccess((string) $user['role'], !empty($user['is_coordinator']), 'subjects', true);
        $departmentId = (int) ($_GET['department_id'] ?? 0);
        $search = trim((string) ($_GET['q'] ?? ''));

        echo View::render(
            'subjects/index',
            [
                'title' => 'Matières',
                'user' => Auth::viewUser($user),
                'canManage' => $canManage,
                'departments' => Department::options(),
                'departmentId' => $departmentId,
                'search' => $search,
                'rows' => Subject::allWithCounts($departmentId, $search),
                'csrfToken' => Csrf::token(),
                'flashes' => flash_get(),
                'currentPath' => '/subjects',
            ],
            'layout'
        );
    }

    public function createForm(): void
    {
        $user = Auth::requireAccess('subjects', true);

        echo View::render(
            'subjects/form',
            [
                'title' => 'Nouvelle matière',
                'user' => Auth::viewUser($user),
                'subject' => null,
                'departments' => Department::options(),
                'csrfToken' => Csrf::token(),
                'flashes' => flash_get(),
                'currentPath' => '/subjects',
            ],
            'layout'
        );
    }

    public function store(): void
    {
        Csrf::requireValid();
        $user = Auth::requireAccess('subjects', true);

        $name = trim((string) ($_POST['subject_name'] ?? ''));
        $departmentId = (int) ($_POST['department_id'] ?? 0);

        $errors = Subject::validate($name, $departmentId);
        if ($errors === [] && Department::findById($departmentId) === null) {
            $errors[] = 'Le département sélectionné est introuvable.';
        }
        if ($errors === [] && Subject::existsInDepartment($departmentId, $name, 0)) {
            $errors[] = 'Cette matière existe déjà dans ce département.';
        }

        if ($errors !== []) {
            foreach ($errors as $error) {
                flash_set('error', $error);
            }
            redirect('/subjects/create');
        }

        $newId = Database::audited(
            static fn () => Subject::create($name, $departmentId),
            static fn (int $newId) => AuditLog::write(
                (int) $user['user_id'],
                'subject_created',
                'subjects',
                $newId,
                sprintf('Création de la matière « %s » (département #%d).', $name, $departmentId)
            )
        );

        flash_set('success', 'Matière ajoutée.');
        redirect('/subjects');
    }

    public function editForm(): void
    {
        $user = Auth::requireAccess('subjects', true);
        $subjectId = (int) ($_GET['id'] ?? 0);
        $subject = $subjectId > 0 ? Subject::findById($subjectId) : null;

        if ($subject === null) {
            http_response_code(404);
            echo View::render('errors/404', [
                'title' => 'Matière introuvable',
                'message' => 'La matière demandée n’existe pas.',
            ]);
            return;
        }

        echo View::render(
            'subjects/form',
            [
                'title' => 'Modifier la matière',
                'user' => Auth::viewUser($user),
                'subject' => $subject,
                'departments' => Department::options(),
                'csrfToken' => Csrf::token(),
                'flashes' => flash_get(),
                'currentPath' => '/subjects',
            ],
            'layout'
        );
    }

    public function update(): void
    {
        Csrf::requireValid();
        $user = Auth::requireAccess('subjects', true);

        $subjectId = (int) ($_POST['subject_id'] ?? 0);
        $subject = $subjectId > 0 ? Subject::findById($subjectId) : null;
        if ($subject === null) {
            flash_set('error', 'Matière introuvable.');
            redirect('/subjects');
        }

        $name = trim((string) ($_POST['subject_name'] ?? ''));
        $departmentId = (int) ($_POST['department_id'] ?? 0);

        $errors = Subject::validate($name, $departmentId);
        if ($errors === [] && Department::findById($departmentId) === null) {
            $errors[] = 'Le département sélectionné est introuvable.';
        }
        if ($errors === [] && Subject::existsInDepartment($departmentId, $name, $subjectId)) {
            $errors[] = 'Une autre matière porte déjà ce nom dans ce département.';
        }

        if ($errors !== []) {
            foreach ($errors as $error) {
                flash_set('error', $error);
            }
            redirect('/subjects/edit?id=' . $subjectId);
        }

        Database::audited(
            static fn () => Subject::update($subjectId, $name, $departmentId),
            static fn () => AuditLog::write(
                (int) $user['user_id'],
                'subject_updated',
                'subjects',
                $subjectId,
                sprintf(
                    'Modification matière « %s » → « %s » (département #%d).',
                    (string) $subject['subject_name'],
                    $name,
                    $departmentId
                )
            )
        );

        flash_set('success', 'Matière mise à jour.');
        redirect('/subjects');
    }

    public function delete(): void
    {
        Csrf::requireValid();
        $user = Auth::requireAccess('subjects', true);

        $subjectId = (int) ($_POST['subject_id'] ?? 0);
        $subject = $subjectId > 0 ? Subject::findById($subjectId) : null;
        if ($subject === null) {
            flash_set('error', 'Matière introuvable.');
            redirect('/subjects');
        }

        $usage = Subject::usageCounts($subjectId);
        if ($usage['total'] > 0) {
            flash_set(
                'error',
                sprintf(
                    'Suppression refusée : cette matière est utilisée (%d affectation(s), %d créneau(x), %d plan(s) de cours).',
                    $usage['assignments'],
                    $usage['timetables'],
                    $usage['plans']
                )
            );
            redirect('/subjects');
        }

        $deleted = Database::audited(
            static fn () => Subject::deleteIfUnused($subjectId),
            static fn () => AuditLog::write(
                (int) $user['user_id'],
                'subject_deleted',
                'subjects',
                $subjectId,
                sprintf('Suppression de la matière inutilisée « %s ».', (string) $subject['subject_name'])
            )
        );
        if (!$deleted) {
            flash_set('error', 'Suppression refusée : cette matière vient d’être utilisée.');
            redirect('/subjects');
        }

        flash_set('success', 'Matière supprimée.');
        redirect('/subjects');
    }
}
