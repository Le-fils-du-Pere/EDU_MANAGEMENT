<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Csrf;
use App\Core\Database;
use App\Core\View;
use App\Models\AuditLog;
use App\Models\LessonPlan;
use App\Models\Subject;
use App\Models\TeachingAssignment;
use RuntimeException;

/**
 * Gestion des plans de cours (EF-27 et EF-28).
 *
 * Matrice SRS :
 * - ADMINISTRATIF : aucun accès (403)
 * - PEDAGOGIQUE : ses propres plans uniquement (403 sur le plan d'un autre)
 * - COORDINATEUR & ADMIN : tous les plans + validation / renvoi (jamais son propre plan)
 */
final class LessonPlanController
{
    public function index(): void
    {
        $user = Auth::requireAccess('lesson_plans');
        $role = (string) $user['role'];
        $isCoordinator = !empty($user['is_coordinator']);
        $isReviewer = LessonPlan::isReviewerRole($role, $isCoordinator);
        $actorStaffId = isset($user['staff_id']) ? (int) $user['staff_id'] : null;

        $restrictStaffId = $isReviewer ? null : (int) ($actorStaffId ?? 0);
        $filters = [
            'status' => trim((string) ($_GET['status'] ?? '')),
            'subject_id' => (int) ($_GET['subject_id'] ?? 0),
            'staff_id' => $isReviewer ? (int) ($_GET['staff_id'] ?? 0) : 0,
        ];
        $page = max(1, (int) ($_GET['page'] ?? 1));
        $result = LessonPlan::listPaginated($filters, $restrictStaffId, $page);

        echo View::render(
            'lesson_plans/index',
            [
                'title' => $isReviewer ? 'Plans de cours' : 'Mes plans de cours',
                'user' => Auth::viewUser($user),
                'isReviewer' => $isReviewer,
                'canCreate' => $actorStaffId !== null && $actorStaffId > 0,
                'filters' => $filters,
                'statusLabels' => LessonPlan::STATUS_LABELS,
                'subjects' => Subject::options(),
                'staffOptions' => $isReviewer ? TeachingAssignment::activeStaffOptions() : [],
                'rows' => $result['rows'],
                'total' => $result['total'],
                'page' => $result['page'],
                'pages' => $result['pages'],
                'csrfToken' => Csrf::token(),
                'flashes' => flash_get(),
                'currentPath' => '/lesson-plans',
            ],
            'layout'
        );
    }

    public function show(): void
    {
        $user = Auth::requireAccess('lesson_plans');
        $planId = (int) ($_GET['id'] ?? 0);
        $plan = $planId > 0 ? LessonPlan::findById($planId) : null;

        if ($plan === null) {
            http_response_code(404);
            echo View::render('errors/404', [
                'title' => 'Plan de cours introuvable',
                'message' => 'Le plan de cours demandé n’existe pas.',
            ]);
            return;
        }

        $actorStaffId = isset($user['staff_id']) ? (int) $user['staff_id'] : null;
        $role = (string) $user['role'];
        $isCoordinator = !empty($user['is_coordinator']);

        // Test officiel Prompt 11 : ouvrir le plan d'un autre enseignant -> 403
        if (!LessonPlan::canView($plan, $actorStaffId, $role, $isCoordinator)) {
            Auth::forbidden('Vous ne pouvez consulter que vos propres plans de cours.');
        }

        echo View::render(
            'lesson_plans/show',
            [
                'title' => (string) $plan['topic'],
                'user' => Auth::viewUser($user),
                'plan' => $plan,
                'statusLabels' => LessonPlan::STATUS_LABELS,
                'canEdit' => LessonPlan::canEdit($plan, $actorStaffId),
                'canSubmit' => LessonPlan::canSubmit($plan, $actorStaffId),
                'canReview' => LessonPlan::canReview($plan, $actorStaffId, $role, $isCoordinator),
                'isOwner' => $actorStaffId !== null && $actorStaffId > 0 && (int) $plan['staff_id'] === $actorStaffId,
                'csrfToken' => Csrf::token(),
                'flashes' => flash_get(),
                'currentPath' => '/lesson-plans',
            ],
            'layout'
        );
    }

    public function createForm(): void
    {
        $user = Auth::requireAccess('lesson_plans');
        $actorStaffId = isset($user['staff_id']) ? (int) $user['staff_id'] : 0;

        if ($actorStaffId <= 0) {
            flash_set('error', 'Votre compte n’est pas rattaché à un dossier enseignant.');
            redirect('/lesson-plans');
        }

        echo View::render(
            'lesson_plans/form',
            [
                'title' => 'Nouveau plan de cours',
                'user' => Auth::viewUser($user),
                'plan' => null,
                'subjects' => Subject::options(),
                'today' => date('Y-m-d'),
                'csrfToken' => Csrf::token(),
                'flashes' => flash_get(),
                'currentPath' => '/lesson-plans',
            ],
            'layout'
        );
    }

    public function store(): void
    {
        $user = Auth::requireAccess('lesson_plans');
        Csrf::requireValid();

        $actorUserId = (int) $user['user_id'];
        $actorStaffId = isset($user['staff_id']) ? (int) $user['staff_id'] : 0;
        $submitNow = ((string) ($_POST['intent'] ?? 'draft')) === 'submit';

        $data = [
            'staff_id' => $actorStaffId,
            'subject_id' => (int) ($_POST['subject_id'] ?? 0),
            'topic' => trim((string) ($_POST['topic'] ?? '')),
            'date' => trim((string) ($_POST['date'] ?? '')),
            'content' => trim((string) ($_POST['content'] ?? '')),
            'status' => $submitNow ? 'soumis' : 'brouillon',
        ];

        $errors = LessonPlan::validate($data);
        if ($errors === [] && Subject::findById($data['subject_id']) === null) {
            $errors[] = 'La matière sélectionnée est introuvable.';
        }
        if ($errors !== []) {
            foreach ($errors as $error) {
                flash_set('error', $error);
            }
            redirect('/lesson-plans/create');
        }

        try {
            $planId = Database::audited(
                static fn () => LessonPlan::create($data, $submitNow),
                static fn (int $planId) => AuditLog::write(
                    $actorUserId,
                    $submitNow ? 'lesson_plan_submitted' : 'lesson_plan_created',
                    'lesson_plans',
                    $planId,
                    sprintf('Plan « %s » (%s).', $data['topic'], $data['status'])
                )
            );
        } catch (RuntimeException $exception) {
            flash_set('error', public_error($exception));
            redirect('/lesson-plans/create');
        }

        flash_set('success', $submitNow ? 'Plan de cours créé et soumis pour validation.' : 'Brouillon enregistré.');
        redirect('/lesson-plans/show?id=' . $planId);
    }

    public function editForm(): void
    {
        $user = Auth::requireAccess('lesson_plans');
        $planId = (int) ($_GET['id'] ?? 0);
        $plan = $planId > 0 ? LessonPlan::findById($planId) : null;

        if ($plan === null) {
            http_response_code(404);
            echo View::render('errors/404', [
                'title' => 'Plan de cours introuvable',
                'message' => 'Le plan de cours demandé n’existe pas.',
            ]);
            return;
        }

        $actorStaffId = isset($user['staff_id']) ? (int) $user['staff_id'] : null;
        if (!LessonPlan::canEdit($plan, $actorStaffId)) {
            Auth::forbidden('Vous ne pouvez modifier que vos propres brouillons ou plans à corriger.');
        }

        echo View::render(
            'lesson_plans/form',
            [
                'title' => 'Modifier le plan de cours',
                'user' => Auth::viewUser($user),
                'plan' => $plan,
                'subjects' => Subject::options(),
                'today' => date('Y-m-d'),
                'csrfToken' => Csrf::token(),
                'flashes' => flash_get(),
                'currentPath' => '/lesson-plans',
            ],
            'layout'
        );
    }

    public function update(): void
    {
        $user = Auth::requireAccess('lesson_plans');
        Csrf::requireValid();

        $planId = (int) ($_POST['plan_id'] ?? 0);
        $plan = $planId > 0 ? LessonPlan::findById($planId) : null;

        if ($plan === null) {
            http_response_code(404);
            echo View::render('errors/404', [
                'title' => 'Plan de cours introuvable',
                'message' => 'Le plan de cours demandé n’existe pas.',
            ]);
            return;
        }

        $actorUserId = (int) $user['user_id'];
        $actorStaffId = isset($user['staff_id']) ? (int) $user['staff_id'] : null;
        if (!LessonPlan::canEdit($plan, $actorStaffId)) {
            Auth::forbidden('Modification non autorisée pour ce plan de cours.');
        }

        $data = [
            'staff_id' => (int) $plan['staff_id'],
            'subject_id' => (int) ($_POST['subject_id'] ?? 0),
            'topic' => trim((string) ($_POST['topic'] ?? '')),
            'date' => trim((string) ($_POST['date'] ?? '')),
            'content' => trim((string) ($_POST['content'] ?? '')),
        ];

        $errors = LessonPlan::validate($data);
        if ($errors === [] && Subject::findById($data['subject_id']) === null) {
            $errors[] = 'La matière sélectionnée est introuvable.';
        }
        if ($errors !== []) {
            foreach ($errors as $error) {
                flash_set('error', $error);
            }
            redirect('/lesson-plans/edit?id=' . $planId);
        }

        $submitNow = ((string) ($_POST['intent'] ?? 'save')) === 'submit';
        try {
            Database::audited(
                static function () use ($planId, $plan, $data, $submitNow): void {
                    LessonPlan::update($planId, $data);
                    if ($submitNow) {
                        LessonPlan::submit($planId, (int) $plan['staff_id'], $data['topic']);
                    }
                },
                static fn () => AuditLog::write(
                    $actorUserId,
                    $submitNow ? 'lesson_plan_submitted' : 'lesson_plan_updated',
                    'lesson_plans',
                    $planId,
                    $submitNow ? 'Soumission après modification.' : 'Modification du brouillon.'
                )
            );
        } catch (RuntimeException $exception) {
            flash_set('error', public_error($exception));
            redirect('/lesson-plans/show?id=' . $planId);
        }

        flash_set('success', $submitNow ? 'Plan mis à jour et soumis pour validation.' : 'Modifications enregistrées.');
        redirect('/lesson-plans/show?id=' . $planId);
    }

    public function submit(): void
    {
        $user = Auth::requireAccess('lesson_plans');
        Csrf::requireValid();

        $planId = (int) ($_POST['plan_id'] ?? 0);
        $plan = $planId > 0 ? LessonPlan::findById($planId) : null;

        if ($plan === null) {
            http_response_code(404);
            echo View::render('errors/404', [
                'title' => 'Plan de cours introuvable',
                'message' => 'Le plan de cours demandé n’existe pas.',
            ]);
            return;
        }

        $actorStaffId = isset($user['staff_id']) ? (int) $user['staff_id'] : null;
        if (!LessonPlan::canSubmit($plan, $actorStaffId)) {
            Auth::forbidden('Vous ne pouvez soumettre que vos propres brouillons ou plans à corriger.');
        }

        try {
            Database::audited(
                static fn () => LessonPlan::submit($planId, (int) $plan['staff_id'], (string) $plan['topic']),
                static fn () => AuditLog::write((int) $user['user_id'], 'lesson_plan_submitted', 'lesson_plans', $planId, 'Plan soumis pour validation.')
            );
        } catch (RuntimeException $exception) {
            flash_set('error', public_error($exception));
            redirect('/lesson-plans/show?id=' . $planId);
        }
        flash_set('success', 'Plan de cours soumis pour validation.');
        redirect('/lesson-plans/show?id=' . $planId);
    }

    public function review(): void
    {
        $user = Auth::requireAccess('lesson_plans');
        Csrf::requireValid();

        $planId = (int) ($_POST['plan_id'] ?? 0);
        $plan = $planId > 0 ? LessonPlan::findById($planId) : null;

        if ($plan === null) {
            http_response_code(404);
            echo View::render('errors/404', [
                'title' => 'Plan de cours introuvable',
                'message' => 'Le plan de cours demandé n’existe pas.',
            ]);
            return;
        }

        $actorUserId = (int) $user['user_id'];
        $actorStaffId = isset($user['staff_id']) ? (int) $user['staff_id'] : null;
        $role = (string) $user['role'];
        $isCoordinator = !empty($user['is_coordinator']);

        if (!LessonPlan::canReview($plan, $actorStaffId, $role, $isCoordinator)) {
            Auth::forbidden('Action interdite : vous ne pouvez jamais valider ni renvoyer votre propre plan ou un plan non soumis.');
        }

        $decision = trim((string) ($_POST['decision'] ?? ''));
        $comment = trim((string) ($_POST['review_comment'] ?? ''));
        $errors = LessonPlan::validateReview($decision, $comment);

        if ($errors !== []) {
            foreach ($errors as $error) {
                flash_set('error', $error);
            }
            redirect('/lesson-plans/show?id=' . $planId);
        }

        $authorUserId = isset($plan['author_user_id']) ? (int) $plan['author_user_id'] : null;

        try {
            Database::audited(
                static fn () => LessonPlan::review($planId, $actorUserId, $decision, $comment, $authorUserId, (string) $plan['topic']),
                static fn () => AuditLog::write(
                    $actorUserId,
                    $decision === 'valide' ? 'lesson_plan_approved' : 'lesson_plan_returned',
                    'lesson_plans',
                    $planId,
                    sprintf('Décision : %s.', LessonPlan::statusLabel($decision))
                )
            );
        } catch (RuntimeException $exception) {
            flash_set('error', public_error($exception));
            redirect('/lesson-plans/show?id=' . $planId);
        }

        flash_set(
            'success',
            $decision === 'valide' ? 'Plan de cours validé.' : 'Plan de cours renvoyé à corriger avec commentaire.'
        );
        redirect('/lesson-plans/show?id=' . $planId);
    }
}
