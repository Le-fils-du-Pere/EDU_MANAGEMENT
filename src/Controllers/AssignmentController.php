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
use App\Models\Subject;
use App\Models\TeachingAssignment;
use App\Models\Timetable;

/**
 * Gestion des affectations d'enseignement (EF-24).
 * Matrice SRS : ADMIN et COORDINATEUR gèrent (G) ; ADMINISTRATIF et PÉDAGOGIQUE consultent (C).
 */
final class AssignmentController
{
    public function index(): void
    {
        $user = Auth::requireAccess('assignments');
        $canManage = Auth::canRoleAccess((string) $user['role'], !empty($user['is_coordinator']), 'assignments', true);

        $filters = [
            'department_id' => (int) ($_GET['department_id'] ?? 0),
            'subject_id' => (int) ($_GET['subject_id'] ?? 0),
            'staff_id' => (int) ($_GET['staff_id'] ?? 0),
            'class_label' => trim((string) ($_GET['class_label'] ?? '')),
        ];
        $page = max(1, (int) ($_GET['page'] ?? 1));
        $result = TeachingAssignment::listPaginated($filters, $page);

        echo View::render(
            'assignments/index',
            [
                'title' => 'Affectations d’enseignement',
                'user' => Auth::viewUser($user),
                'canManage' => $canManage,
                'filters' => $filters,
                'departments' => Department::options(),
                'subjects' => Subject::options(),
                'staffOptions' => TeachingAssignment::activeStaffOptions(),
                'classes' => TeachingAssignment::distinctClasses(),
                'rows' => $result['rows'],
                'total' => $result['total'],
                'page' => $result['page'],
                'pages' => $result['pages'],
                'csrfToken' => Csrf::token(),
                'flashes' => flash_get(),
                'currentPath' => '/assignments',
            ],
            'layout'
        );
    }

    public function createForm(): void
    {
        $user = Auth::requireAccess('assignments', true);

        echo View::render(
            'assignments/form',
            [
                'title' => 'Nouvelle affectation',
                'user' => Auth::viewUser($user),
                'staffOptions' => TeachingAssignment::activeStaffOptions(),
                'subjects' => Subject::options(),
                'classes' => TeachingAssignment::distinctClasses(),
                'csrfToken' => Csrf::token(),
                'flashes' => flash_get(),
                'currentPath' => '/assignments',
            ],
            'layout'
        );
    }

    public function store(): void
    {
        Csrf::requireValid();
        $user = Auth::requireAccess('assignments', true);

        $staffId = (int) ($_POST['staff_id'] ?? 0);
        $subjectId = (int) ($_POST['subject_id'] ?? 0);
        $classLabel = TeachingAssignment::normalizeClassLabel((string) ($_POST['class_label'] ?? ''));

        $errors = TeachingAssignment::validate($staffId, $subjectId, $classLabel);

        $staff = null;
        if ($errors === []) {
            $staff = Staff::findById($staffId);
            if ($staff === null || (string) ($staff['status'] ?? '') !== 'actif') {
                $errors[] = 'L’enseignant sélectionné doit correspondre à un dossier actif.';
            }
        }

        $subject = null;
        if ($errors === []) {
            $subject = Subject::findById($subjectId);
            if ($subject === null) {
                $errors[] = 'La matière sélectionnée est introuvable.';
            }
        }

        if ($errors === [] && TeachingAssignment::existsDuplicate($staffId, $subjectId, $classLabel)) {
            $errors[] = 'Cette affectation existe déjà (même enseignant, même matière et même classe).';
        }

        if ($errors !== []) {
            foreach ($errors as $error) {
                flash_set('error', $error);
            }
            redirect('/assignments/create');
        }

        $newId = Database::audited(
            static fn () => TeachingAssignment::create($staffId, $subjectId, $classLabel),
            static fn (int $newId) => AuditLog::write(
                (int) $user['user_id'],
                'assignment_created',
                'teaching_assignments',
                $newId,
                sprintf(
                    'Affectation de %s à « %s » pour la classe %s.',
                    (string) ($staff['name'] ?? '#' . $staffId),
                    (string) ($subject['subject_name'] ?? '#' . $subjectId),
                    $classLabel
                )
            )
        );

        flash_set('success', 'Affectation enregistrée.');
        redirect('/assignments');
    }

    public function delete(): void
    {
        Csrf::requireValid();
        $user = Auth::requireAccess('assignments', true);

        $assignmentId = (int) ($_POST['assignment_id'] ?? 0);
        $assignment = $assignmentId > 0 ? TeachingAssignment::findById($assignmentId) : null;
        if ($assignment === null) {
            flash_set('error', 'Affectation introuvable.');
            redirect('/assignments');
        }

        $slotCount = TeachingAssignment::timetableCountFor(
            (int) $assignment['staff_id'],
            (int) $assignment['subject_id'],
            (string) $assignment['class_label']
        );
        if ($slotCount > 0) {
            flash_set(
                'error',
                sprintf(
                    'Suppression refusée : %d créneau(x) d’emploi du temps utilisent cette affectation.',
                    $slotCount
                )
            );
            redirect('/assignments');
        }

        $deleted = Timetable::underLock(static fn () => Database::audited(
            static fn () => TeachingAssignment::deleteIfUnused($assignmentId),
            static fn () => AuditLog::write(
                (int) $user['user_id'],
                'assignment_deleted',
                'teaching_assignments',
                $assignmentId,
                sprintf(
                    'Suppression de l’affectation %s — %s — %s.',
                    (string) $assignment['staff_name'],
                    (string) $assignment['subject_name'],
                    (string) $assignment['class_label']
                )
            )
        ));
        if (!$deleted) {
            flash_set('error', 'Suppression refusée : cette affectation vient d’être utilisée.');
            redirect('/assignments');
        }

        flash_set('success', 'Affectation supprimée.');
        redirect('/assignments');
    }
}
