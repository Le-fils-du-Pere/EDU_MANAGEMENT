<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Csrf;
use App\Core\Database;
use App\Core\View;
use App\Models\AuditLog;
use App\Models\Staff;
use App\Models\Subject;
use App\Models\TeachingAssignment;
use App\Models\Timetable;

/**
 * Gestion et consultation des emplois du temps (EF-25 et EF-26).
 * Matrice SRS : ADMIN et COORDINATEUR gèrent (G) ; ADMINISTRATIF consulte (C) ;
 * PÉDAGOGIQUE consulte son propre emploi du temps (S/C).
 */
final class TimetableController
{
    private const MISSING_ASSIGNMENT_REFUSED = 'Cet enseignant n’est pas affecté à cette matière dans cette classe. '
        . 'Créez d’abord l’affectation dans « Affectations », ou demandez à l’administrateur de planifier ce créneau.';
    private const MISSING_ASSIGNMENT_WARNING = 'Attention : cet enseignant n’est pas affecté à cette matière dans cette classe. '
        . 'Le créneau est enregistré ; créez l’affectation si elle doit exister.';

    public function index(): void
    {
        $user = Auth::requireAccess('timetables');
        $role = Auth::effectiveRole($user);
        $canManage = Auth::canRoleAccess((string) $user['role'], !empty($user['is_coordinator']), 'timetables', true);

        $restrictStaffId = $role === 'PEDAGOGIQUE' ? (int) ($user['staff_id'] ?? 0) : null;
        $view = in_array((string) ($_GET['view'] ?? 'all'), ['all', 'teacher', 'class', 'room'], true)
            ? (string) ($_GET['view'] ?? 'all')
            : 'all';
        $value = trim((string) ($_GET['value'] ?? ''));

        if ($restrictStaffId !== null) {
            $view = 'teacher';
            $value = (string) $restrictStaffId;
        }

        $slots = Timetable::listFiltered($view, $value, $restrictStaffId);
        $filterOpts = Timetable::filterOptions();

        echo View::render(
            'timetables/index',
            [
                'title' => 'Emplois du temps',
                'user' => Auth::viewUser($user),
                'canManage' => $canManage,
                'isSelfScoped' => $restrictStaffId !== null,
                'view' => $view,
                'value' => $value,
                'days' => Timetable::DAYS,
                'grouped' => Timetable::groupByDay($slots),
                'slots' => $slots,
                'staffOptions' => TeachingAssignment::activeStaffOptions(),
                'classes' => $filterOpts['classes'],
                'rooms' => $filterOpts['rooms'],
                'csrfToken' => Csrf::token(),
                'flashes' => flash_get(),
                'currentPath' => '/timetables',
            ],
            'layout'
        );
    }

    public function printView(): void
    {
        $user = Auth::requireAccess('timetables');
        $role = Auth::effectiveRole($user);
        $restrictStaffId = $role === 'PEDAGOGIQUE' ? (int) ($user['staff_id'] ?? 0) : null;

        $view = in_array((string) ($_GET['view'] ?? 'all'), ['all', 'teacher', 'class', 'room'], true)
            ? (string) ($_GET['view'] ?? 'all')
            : 'all';
        $value = trim((string) ($_GET['value'] ?? ''));

        if ($restrictStaffId !== null) {
            $view = 'teacher';
            $value = (string) $restrictStaffId;
        }

        $slots = Timetable::listFiltered($view, $value, $restrictStaffId);
        $subtitle = match ($view) {
            'teacher' => 'Vue par enseignant' . ($value !== '' ? ' #' . $value : ''),
            'class' => 'Vue par classe : ' . ($value !== '' ? $value : 'Toutes'),
            'room' => 'Vue par salle : ' . ($value !== '' ? $value : 'Toutes'),
            default => 'Vue globale de l’établissement',
        };

        echo View::render(
            'timetables/print',
            [
                'title' => 'Emploi du temps imprimable',
                'subtitle' => $subtitle,
                'days' => Timetable::DAYS,
                'grouped' => Timetable::groupByDay($slots),
                'view' => $view,
                'value' => $value,
            ]
        );
    }

    public function createForm(): void
    {
        $user = Auth::requireAccess('timetables', true);
        $filterOpts = Timetable::filterOptions();

        echo View::render(
            'timetables/form',
            [
                'title' => 'Planifier un créneau',
                'user' => Auth::viewUser($user),
                'slot' => null,
                'days' => Timetable::DAYS,
                'staffOptions' => TeachingAssignment::activeStaffOptions(),
                'subjects' => Subject::options(),
                'classes' => $filterOpts['classes'],
                'rooms' => $filterOpts['rooms'],
                'csrfToken' => Csrf::token(),
                'flashes' => flash_get(),
                'currentPath' => '/timetables',
            ],
            'layout'
        );
    }

    public function store(): void
    {
        Csrf::requireValid();
        $user = Auth::requireAccess('timetables', true);

        $data = $this->extractPayload($_POST);
        $errors = Timetable::validateSlot($data);

        if ($errors === [] && Staff::findById((int) $data['staff_id']) === null) {
            $errors[] = 'L’enseignant sélectionné est introuvable.';
        }
        if ($errors === [] && Subject::findById((int) $data['subject_id']) === null) {
            $errors[] = 'La matière sélectionnée est introuvable.';
        }

        if ($errors === []) {
            $saved = Timetable::saveIfFree(
                $data,
                0,
                (string) $user['role'],
                static fn (int $slotId, bool $assigned) => AuditLog::write(
                    (int) $user['user_id'],
                    'timetable_created',
                    'timetables',
                    $slotId,
                    sprintf(
                        'Planification %s %s-%s (%s, %s).',
                        (string) $data['day'],
                        (string) $data['start_time'],
                        (string) $data['end_time'],
                        (string) $data['class_label'],
                        (string) $data['room']
                    ) . ($assigned ? '' : ' Sans affectation correspondante.')
                )
            );
            if (!$saved['allowed']) {
                $errors[] = self::MISSING_ASSIGNMENT_REFUSED;
            }
            if ($saved['conflicts'] !== []) {
                $first = $saved['conflicts'][0];
                $errors[] = sprintf(
                    'Conflit détecté avec %s — %s (%s, %s, %s–%s).',
                    (string) $first['staff_name'],
                    (string) $first['subject_name'],
                    (string) $first['class_label'],
                    (string) $first['room'],
                    Timetable::formatTime((string) $first['start_time']),
                    Timetable::formatTime((string) $first['end_time'])
                );
            }
        }

        if ($errors !== []) {
            foreach ($errors as $error) {
                flash_set('error', $error);
            }
            redirect('/timetables/create');
        }

        flash_set('success', 'Créneau planifié sans conflit.');
        if (!$saved['assigned']) {
            flash_set('warning', self::MISSING_ASSIGNMENT_WARNING);
        }
        redirect('/timetables');
    }

    public function editForm(): void
    {
        $user = Auth::requireAccess('timetables', true);
        $slotId = (int) ($_GET['id'] ?? 0);
        $slot = $slotId > 0 ? Timetable::findById($slotId) : null;

        if ($slot === null) {
            http_response_code(404);
            echo View::render('errors/404', [
                'title' => 'Créneau introuvable',
                'message' => 'Le créneau demandé n’existe pas.',
            ]);
            return;
        }

        $filterOpts = Timetable::filterOptions();

        echo View::render(
            'timetables/form',
            [
                'title' => 'Modifier un créneau',
                'user' => Auth::viewUser($user),
                'slot' => $slot,
                'days' => Timetable::DAYS,
                'staffOptions' => TeachingAssignment::activeStaffOptions(),
                'subjects' => Subject::options(),
                'classes' => $filterOpts['classes'],
                'rooms' => $filterOpts['rooms'],
                'csrfToken' => Csrf::token(),
                'flashes' => flash_get(),
                'currentPath' => '/timetables',
            ],
            'layout'
        );
    }

    public function update(): void
    {
        Csrf::requireValid();
        $user = Auth::requireAccess('timetables', true);

        $slotId = (int) ($_POST['timetable_id'] ?? 0);
        if ($slotId <= 0 || Timetable::findById($slotId) === null) {
            flash_set('error', 'Créneau introuvable.');
            redirect('/timetables');
        }

        $data = $this->extractPayload($_POST);
        $errors = Timetable::validateSlot($data);

        if ($errors === [] && Staff::findById((int) $data['staff_id']) === null) {
            $errors[] = 'L’enseignant sélectionné est introuvable.';
        }
        if ($errors === [] && Subject::findById((int) $data['subject_id']) === null) {
            $errors[] = 'La matière sélectionnée est introuvable.';
        }

        if ($errors === []) {
            $saved = Timetable::saveIfFree(
                $data,
                $slotId,
                (string) $user['role'],
                static fn (int $slotId, bool $assigned) => AuditLog::write(
                    (int) $user['user_id'],
                    'timetable_updated',
                    'timetables',
                    $slotId,
                    sprintf(
                        'Mise à jour %s %s-%s (%s, %s).',
                        (string) $data['day'],
                        (string) $data['start_time'],
                        (string) $data['end_time'],
                        (string) $data['class_label'],
                        (string) $data['room']
                    ) . ($assigned ? '' : ' Sans affectation correspondante.')
                )
            );
            if (!$saved['allowed']) {
                $errors[] = self::MISSING_ASSIGNMENT_REFUSED;
            }
            if ($saved['conflicts'] !== []) {
                $first = $saved['conflicts'][0];
                $errors[] = sprintf(
                    'Conflit détecté avec %s — %s (%s, %s, %s–%s).',
                    (string) $first['staff_name'],
                    (string) $first['subject_name'],
                    (string) $first['class_label'],
                    (string) $first['room'],
                    Timetable::formatTime((string) $first['start_time']),
                    Timetable::formatTime((string) $first['end_time'])
                );
            }
        }

        if ($errors !== []) {
            foreach ($errors as $error) {
                flash_set('error', $error);
            }
            redirect('/timetables/edit?id=' . $slotId);
        }

        flash_set('success', 'Créneau mis à jour.');
        if (!$saved['assigned']) {
            flash_set('warning', self::MISSING_ASSIGNMENT_WARNING);
        }
        redirect('/timetables');
    }

    public function delete(): void
    {
        Csrf::requireValid();
        $user = Auth::requireAccess('timetables', true);

        $slotId = (int) ($_POST['timetable_id'] ?? 0);
        $slot = $slotId > 0 ? Timetable::findById($slotId) : null;
        if ($slot === null) {
            flash_set('error', 'Créneau introuvable.');
            redirect('/timetables');
        }

        Database::audited(
            static fn () => Timetable::delete($slotId),
            static fn () => AuditLog::write(
                (int) $user['user_id'],
                'timetable_deleted',
                'timetables',
                $slotId,
                sprintf(
                    'Suppression %s %s-%s (%s, %s).',
                    (string) $slot['day'],
                    Timetable::formatTime((string) $slot['start_time']),
                    Timetable::formatTime((string) $slot['end_time']),
                    (string) $slot['class_label'],
                    (string) $slot['room']
                )
            )
        );

        flash_set('success', 'Créneau supprimé.');
        redirect('/timetables');
    }

    /**
     * @param array<string, mixed> $post
     * @return array<string, mixed>
     */
    private function extractPayload(array $post): array
    {
        return [
            'staff_id' => (int) ($post['staff_id'] ?? 0),
            'subject_id' => (int) ($post['subject_id'] ?? 0),
            // Espaces normalisés : « Salle  B1 » et « Salle B1 » désignent la même salle.
            'class_label' => TeachingAssignment::normalizeClassLabel((string) ($post['class_label'] ?? '')),
            'day' => strtolower(trim((string) ($post['day'] ?? ''))),
            'start_time' => trim((string) ($post['start_time'] ?? '')),
            'end_time' => trim((string) ($post['end_time'] ?? '')),
            'room' => TeachingAssignment::normalizeClassLabel((string) ($post['room'] ?? '')),
        ];
    }
}
