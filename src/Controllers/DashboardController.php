<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Csrf;
use App\Core\View;
use App\Models\Attendance;
use App\Models\LeaveRequest;
use App\Models\LessonPlan;
use App\Models\Staff;
use App\Models\Task;
use App\Models\TeachingAssignment;
use App\Models\Timetable;

/**
 * Tableaux de bord par rôle (EF-30, section 8 de la conception).
 * Les totaux réutilisent les requêtes des listes : un indicateur et la page qu'il ouvre concordent.
 */
final class DashboardController
{
    private const LIST_SIZE = 5;

    public function index(): void
    {
        $user = Auth::requireAuth();
        $isTeaching = strtoupper((string) $user['role']) === 'PEDAGOGIQUE';

        echo View::render(
            $isTeaching ? 'dashboard/teaching' : 'dashboard/administrative',
            [
                'title' => 'Tableau de bord',
                'user' => Auth::viewUser($user),
                'csrfToken' => Csrf::token(),
                'flashes' => flash_get(),
                'currentPath' => '/',
            ] + ($isTeaching ? $this->teachingData($user) : $this->administrativeData($user)),
            'layout'
        );
    }

    /**
     * Vidéo de présentation, réservée aux utilisateurs connectés.
     */
    public function presentation(): void
    {
        echo View::render('dashboard/presentation', [
            'title' => 'Présentation',
            'user' => Auth::viewUser(Auth::requireAuth()),
            'csrfToken' => Csrf::token(),
            'flashes' => flash_get(),
            'currentPath' => '/presentation',
        ], 'layout');
    }

    /**
     * @param array<string, mixed> $user
     * @return array<string, mixed>
     */
    private function administrativeData(array $user): array
    {
        $overdue = $this->tasks($user, ['overdue' => true]);

        return [
            'headcount' => Staff::activeCountByDepartment(),
            'attendance' => Attendance::summaryForDate(date('Y-m-d')),
            'pendingLeaves' => LeaveRequest::listPaginated(['status' => 'en_attente'])['total'],
            'overdueTotal' => $overdue['total'],
            'overdueTasks' => array_slice($overdue['rows'], 0, self::LIST_SIZE),
            'tasksByStatus' => $this->tasksByStatus($user),
        ];
    }

    /**
     * @param array<string, mixed> $user
     * @return array<string, mixed>
     */
    private function teachingData(array $user): array
    {
        $staffId = (int) ($user['staff_id'] ?? 0);
        $isCoordinator = !empty($user['is_coordinator']);
        $data = ['staffId' => $staffId, 'isCoordinator' => $isCoordinator];

        // Sans dossier du personnel, aucun filtre par personne n'est possible : rien n'est chargé.
        if ($staffId <= 0) {
            return $data;
        }

        $today = Timetable::dayKey(date('Y-m-d'));
        $assignments = TeachingAssignment::listPaginated(['staff_id' => $staffId]);
        $myTasks = $this->tasks($user, ['assigned_to' => $staffId]);
        $myOpenTasks = array_filter(
            $myTasks['rows'],
            static fn (array $task): bool => in_array($task['status'], Task::OPEN_STATUSES, true)
        );

        return $data + [
            'todaySlots' => Timetable::groupByDay(Timetable::listFiltered('teacher', '', $staffId))[$today],
            'todayLabel' => Timetable::DAYS[$today],
            'assignments' => array_slice($assignments['rows'], 0, self::LIST_SIZE),
            'assignmentTotal' => $assignments['total'],
            'plansByStatus' => LessonPlan::countByStatus($staffId),
            'plansToReview' => $isCoordinator ? LessonPlan::countToReview($staffId) : 0,
            'myTasksByStatus' => $this->tasksByStatus($user, $staffId),
            'myOpenTasks' => array_slice($myOpenTasks, 0, self::LIST_SIZE),
            'overdueTotal' => $this->tasks($user, ['overdue' => true])['total'],
        ];
    }

    /**
     * @param array<string, mixed> $user
     * @param array<string, mixed> $filters
     * @return array{rows: list<array<string, mixed>>, total: int, page: int, pages: int}
     */
    private function tasks(array $user, array $filters): array
    {
        return Task::listPaginated($filters, 1, ...$this->scope($user));
    }

    /**
     * @param array<string, mixed> $user
     * @return array<string, int>
     */
    private function tasksByStatus(array $user, int $assignedTo = 0): array
    {
        return Task::countByStatus($assignedTo, ...$this->scope($user));
    }

    /**
     * Portée de l'utilisateur sur les tâches : identifiant, dossier, rôle, coordination, département.
     *
     * @param array<string, mixed> $user
     * @return array{int, int|null, string, bool, int|null}
     */
    private function scope(array $user): array
    {
        $staffId = isset($user['staff_id']) ? (int) $user['staff_id'] : null;
        $record = $staffId !== null && !empty($user['is_coordinator']) ? Staff::findById($staffId) : null;

        return [
            (int) $user['user_id'],
            $staffId,
            (string) $user['role'],
            !empty($user['is_coordinator']),
            $record !== null ? (int) $record['department_id'] : null,
        ];
    }
}
