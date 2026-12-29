<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use PDO;
use RuntimeException;

/**
 * Modèle PDO des plans de cours (EF-27 et EF-28).
 *
 * Règles métier :
 * - Cycle : brouillon -> soumis -> valide | a_corriger -> soumis.
 * - Un enseignant (PEDAGOGIQUE) ne voit que ses propres plans.
 * - Nul ne peut valider ou renvoyer son propre plan (y compris ADMIN / COORDINATEUR).
 * - Le renvoi (a_corriger) exige un commentaire obligatoire non vide.
 */
final class LessonPlan
{
    public const PER_PAGE = 25;
    public const MAX_CONTENT_LENGTH = 15000;
    public const MAX_COMMENT_LENGTH = 5000;

    /** @var array<string, string> */
    public const STATUS_LABELS = [
        'brouillon' => 'Brouillon',
        'soumis' => 'Soumis',
        'valide' => 'Validé',
        'a_corriger' => 'À corriger',
    ];

    /** @var list<string> */
    public const EDITABLE_STATUSES = ['brouillon', 'a_corriger'];

    public static function statusLabel(string $status): string
    {
        return self::STATUS_LABELS[$status] ?? $status;
    }

    public static function isReviewerRole(string $role, bool $isCoordinator): bool
    {
        $r = strtoupper($role);
        return $r === 'ADMIN' || ($r === 'PEDAGOGIQUE' && $isCoordinator);
    }

    /**
     * Contrôle de visibilité d'un plan (EF-27 / ENF-05).
     *
     * @param array<string, mixed> $plan
     */
    public static function canView(array $plan, ?int $actorStaffId, string $role, bool $isCoordinator): bool
    {
        if (self::isReviewerRole($role, $isCoordinator)) {
            return true;
        }

        if (strtoupper($role) === 'PEDAGOGIQUE') {
            return $actorStaffId !== null && $actorStaffId > 0 && (int) ($plan['staff_id'] ?? 0) === $actorStaffId;
        }

        return false;
    }

    /**
     * Seul l'auteur du plan peut modifier ou soumettre un brouillon ou un plan à corriger.
     *
     * @param array<string, mixed> $plan
     */
    public static function canEdit(array $plan, ?int $actorStaffId): bool
    {
        if ($actorStaffId === null || $actorStaffId <= 0) {
            return false;
        }

        if ((int) ($plan['staff_id'] ?? 0) !== $actorStaffId) {
            return false;
        }

        return in_array((string) ($plan['status'] ?? ''), self::EDITABLE_STATUSES, true);
    }

    /**
     * @param array<string, mixed> $plan
     */
    public static function canSubmit(array $plan, ?int $actorStaffId): bool
    {
        return self::canEdit($plan, $actorStaffId);
    }

    /**
     * Un validateur (ADMIN ou COORDINATEUR) peut traiter un plan soumis
     * uniquement s'il n'en est PAS l'auteur (anti-auto-validation stricte).
     *
     * @param array<string, mixed> $plan
     */
    public static function canReview(array $plan, ?int $actorStaffId, string $role, bool $isCoordinator): bool
    {
        if (!self::isReviewerRole($role, $isCoordinator)) {
            return false;
        }

        if ((string) ($plan['status'] ?? '') !== 'soumis') {
            return false;
        }

        if ($actorStaffId !== null && $actorStaffId > 0 && (int) ($plan['staff_id'] ?? 0) === $actorStaffId) {
            return false;
        }

        return true;
    }

    /**
     * Valide les champs d'un plan de cours lors de la création ou de la mise à jour.
     *
     * @param array{staff_id?: int, subject_id?: int, topic?: string, date?: string, content?: string} $data
     * @return list<string>
     */
    public static function validate(array $data): array
    {
        $errors = [];

        if ((int) ($data['staff_id'] ?? 0) <= 0) {
            $errors[] = 'Votre compte doit être rattaché à un dossier du personnel pour créer un plan de cours.';
        }

        if ((int) ($data['subject_id'] ?? 0) <= 0) {
            $errors[] = 'Veuillez sélectionner une matière.';
        }

        $topic = trim((string) ($data['topic'] ?? ''));
        if ($topic === '' || mb_strlen($topic) < 3) {
            $errors[] = 'Le thème du cours doit comporter au moins 3 caractères.';
        } elseif (mb_strlen($topic) > 200) {
            $errors[] = 'Le thème du cours ne peut pas dépasser 200 caractères.';
        }

        $date = trim((string) ($data['date'] ?? ''));
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            $errors[] = 'La date de la séance est invalide (format AAAA-MM-JJ).';
        } else {
            [$y, $m, $d] = array_map('intval', explode('-', $date));
            if (!checkdate($m, $d, $y)) {
                $errors[] = 'La date de la séance n’existe pas.';
            }
        }

        $content = trim((string) ($data['content'] ?? ''));
        if ($content === '' || mb_strlen($content) < 10) {
            $errors[] = 'Le contenu pédagogique doit comporter au moins 10 caractères.';
        } elseif (mb_strlen($content) > self::MAX_CONTENT_LENGTH) {
            $errors[] = 'Le contenu pédagogique ne doit pas dépasser 15000 caractères.';
        }

        return $errors;
    }

    /**
     * Valide une décision de validation ou de renvoi (EF-28).
     *
     * @return list<string>
     */
    public static function validateReview(string $decision, string $comment): array
    {
        $errors = [];

        if (!in_array($decision, ['valide', 'a_corriger'], true)) {
            $errors[] = 'Décision invalide. Choisissez « Valider » ou « Renvoyer à corriger ».';
            return $errors;
        }

        if ($decision === 'a_corriger' && trim($comment) === '') {
            $errors[] = 'Un commentaire est obligatoire pour renvoyer un plan de cours à corriger.';
        }
        if (mb_strlen($comment) > self::MAX_COMMENT_LENGTH) {
            $errors[] = 'Le commentaire ne doit pas dépasser 5000 caractères.';
        }

        return $errors;
    }

    /**
     * Liste paginée filtrable selon la portée de l'utilisateur.
     *
     * @param array{status?: string, subject_id?: int, staff_id?: int} $filters
     * @return array{rows: list<array<string, mixed>>, total: int, page: int, pages: int}
     */
    public static function listPaginated(array $filters, ?int $restrictStaffId, int $page = 1): array
    {
        $pdo = Database::connection();
        $where = [];
        $params = [];

        if ($restrictStaffId !== null) {
            $where[] = 'lp.staff_id = :restrict_staff_id';
            $params[':restrict_staff_id'] = $restrictStaffId;
        } elseif (!empty($filters['staff_id']) && (int) $filters['staff_id'] > 0) {
            $where[] = 'lp.staff_id = :filter_staff_id';
            $params[':filter_staff_id'] = (int) $filters['staff_id'];
        }

        $status = trim((string) ($filters['status'] ?? ''));
        if ($status !== '' && array_key_exists($status, self::STATUS_LABELS)) {
            $where[] = 'lp.status = :status';
            $params[':status'] = $status;
        }

        if (!empty($filters['subject_id']) && (int) $filters['subject_id'] > 0) {
            $where[] = 'lp.subject_id = :subject_id';
            $params[':subject_id'] = (int) $filters['subject_id'];
        }

        $whereSql = $where !== [] ? 'WHERE ' . implode(' AND ', $where) : '';

        $countStmt = $pdo->prepare("SELECT COUNT(*) FROM lesson_plans lp {$whereSql}");
        $countStmt->execute($params);
        $total = (int) $countStmt->fetchColumn();

        $pages = max(1, (int) ceil($total / self::PER_PAGE));
        $currentPage = max(1, min($page, $pages));
        $offset = ($currentPage - 1) * self::PER_PAGE;

        $sql = "SELECT lp.plan_id, lp.staff_id, lp.subject_id, lp.topic, lp.date, lp.content,
                       lp.status, lp.reviewed_by, lp.review_comment,
                       st.name AS staff_name,
                       sub.subject_name,
                       u.username AS reviewer_username,
                       rs.name AS reviewer_name
                FROM lesson_plans lp
                INNER JOIN staff st ON st.staff_id = lp.staff_id
                INNER JOIN subjects sub ON sub.subject_id = lp.subject_id
                LEFT JOIN users u ON u.user_id = lp.reviewed_by
                LEFT JOIN staff rs ON rs.staff_id = u.staff_id
                {$whereSql}
                ORDER BY lp.date DESC, lp.plan_id DESC
                LIMIT :limit OFFSET :offset";

        $stmt = $pdo->prepare($sql);
        foreach ($params as $key => $val) {
            $stmt->bindValue($key, $val, is_int($val) ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
        $stmt->bindValue(':limit', self::PER_PAGE, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();

        return [
            'rows' => $stmt->fetchAll(),
            'total' => $total,
            'page' => $currentPage,
            'pages' => $pages,
        ];
    }

    /**
     * Nombre de plans d'un enseignant par statut (EF-30).
     *
     * @return array<string, int>
     */
    public static function countByStatus(int $staffId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT status, COUNT(*) FROM lesson_plans WHERE staff_id = :staff_id GROUP BY status'
        );
        $stmt->execute(['staff_id' => $staffId]);

        return array_map('intval', array_replace(
            array_fill_keys(array_keys(self::STATUS_LABELS), 0),
            $stmt->fetchAll(PDO::FETCH_KEY_PAIR)
        ));
    }

    /**
     * Plans soumis qu'un validateur peut traiter : tous sauf les siens (EF-28).
     */
    public static function countToReview(int $reviewerStaffId): int
    {
        $stmt = Database::connection()->prepare(
            "SELECT COUNT(*) FROM lesson_plans WHERE status = 'soumis' AND staff_id <> :staff_id"
        );
        $stmt->execute(['staff_id' => $reviewerStaffId]);

        return (int) $stmt->fetchColumn();
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function findById(int $planId): ?array
    {
        $pdo = Database::connection();
        $stmt = $pdo->prepare(
            'SELECT lp.plan_id, lp.staff_id, lp.subject_id, lp.topic, lp.date, lp.content,
                    lp.status, lp.reviewed_by, lp.review_comment,
                    st.name AS staff_name,
                    au.user_id AS author_user_id,
                    sub.subject_name,
                    d.department_name,
                    u.username AS reviewer_username,
                    rs.name AS reviewer_name
             FROM lesson_plans lp
             INNER JOIN staff st ON st.staff_id = lp.staff_id
             LEFT JOIN users au ON au.staff_id = st.staff_id
             INNER JOIN subjects sub ON sub.subject_id = lp.subject_id
             LEFT JOIN departments d ON d.department_id = sub.department_id
             LEFT JOIN users u ON u.user_id = lp.reviewed_by
             LEFT JOIN staff rs ON rs.staff_id = u.staff_id
             WHERE lp.plan_id = :id
             LIMIT 1'
        );
        $stmt->execute([':id' => $planId]);
        $row = $stmt->fetch();

        return $row !== false ? $row : null;
    }

    /**
     * @param array{staff_id: int, subject_id: int, topic: string, date: string, content: string, status: string} $data
     */
    public static function create(array $data, bool $notifyReviewers = false): int
    {
        $pdo = Database::connection();
        $status = $data['status'] === 'soumis' ? 'soumis' : 'brouillon';

        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare(
                'INSERT INTO lesson_plans (staff_id, subject_id, topic, date, content, status, reviewed_by, review_comment)
                 VALUES (:staff_id, :subject_id, :topic, :date, :content, :status, NULL, NULL)'
            );
            $stmt->execute([
                ':staff_id' => $data['staff_id'],
                ':subject_id' => $data['subject_id'],
                ':topic' => trim($data['topic']),
                ':date' => trim($data['date']),
                ':content' => trim($data['content']),
                ':status' => $status,
            ]);
            $planId = (int) $pdo->lastInsertId();

            if ($status === 'soumis' && $notifyReviewers) {
                self::notifyReviewers($pdo, $planId, $data['staff_id'], trim($data['topic']));
            }

            $pdo->commit();
            return $planId;
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw new RuntimeException('Impossible d’enregistrer le plan de cours.', 0, $e);
        }
    }

    /**
     * @param array{subject_id: int, topic: string, date: string, content: string} $data
     */
    public static function update(int $planId, array $data): void
    {
        $pdo = Database::connection();
        $stmt = $pdo->prepare(
            'UPDATE lesson_plans
             SET subject_id = :subject_id,
                 topic = :topic,
                 date = :date,
                 content = :content
             WHERE plan_id = :id AND status IN (\'brouillon\', \'a_corriger\')'
        );
        $stmt->execute([
            ':subject_id' => $data['subject_id'],
            ':topic' => trim($data['topic']),
            ':date' => trim($data['date']),
            ':content' => trim($data['content']),
            ':id' => $planId,
        ]);
    }

    public static function submit(int $planId, int $authorStaffId, string $topic): void
    {
        $pdo = Database::connection();
        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare(
                "UPDATE lesson_plans
                 SET status = 'soumis'
                 WHERE plan_id = :id AND status IN ('brouillon', 'a_corriger')"
            );
            $stmt->execute([':id' => $planId]);
            if ($stmt->rowCount() !== 1) {
                throw new RuntimeException('Ce plan a déjà été soumis.');
            }

            self::notifyReviewers($pdo, $planId, $authorStaffId, $topic);
            $pdo->commit();
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw new RuntimeException('Impossible de soumettre le plan de cours.', 0, $e);
        }
    }

    public static function review(
        int $planId,
        int $reviewerUserId,
        string $decision,
        string $comment,
        ?int $authorUserId,
        string $topic
    ): void {
        $pdo = Database::connection();
        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare(
                "UPDATE lesson_plans
                 SET status = :status,
                     reviewed_by = :reviewed_by,
                     review_comment = :review_comment
                 WHERE plan_id = :id AND status = 'soumis'"
            );
            $stmt->execute([
                ':status' => $decision,
                ':reviewed_by' => $reviewerUserId,
                ':review_comment' => trim($comment) !== '' ? trim($comment) : null,
                ':id' => $planId,
            ]);
            if ($stmt->rowCount() !== 1) {
                throw new RuntimeException('Ce plan n’est plus en attente de validation.');
            }

            if ($authorUserId !== null && $authorUserId > 0) {
                $msg = $decision === 'valide'
                    ? sprintf('Votre plan de cours « %s » a été validé.', $topic)
                    : sprintf('Votre plan de cours « %s » a été renvoyé à corriger.', $topic);

                Notification::send($authorUserId, $msg, '/lesson-plans/show?id=' . $planId);
            }

            $pdo->commit();
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw new RuntimeException('Impossible d’enregistrer la décision sur ce plan.', 0, $e);
        }
    }

    /**
     * Notifie les validateurs (COORDINATEUR / ADMIN) hors auteur du plan.
     */
    private static function notifyReviewers(PDO $pdo, int $planId, int $authorStaffId, string $topic): void
    {
        $stmt = $pdo->prepare(
            "SELECT user_id FROM users
             WHERE status = 'actif'
               AND (role = 'ADMIN' OR (role = 'PEDAGOGIQUE' AND is_coordinator = 1))
               AND (staff_id IS NULL OR staff_id <> :author_staff_id)"
        );
        $stmt->execute([':author_staff_id' => $authorStaffId]);
        $reviewers = $stmt->fetchAll();

        $msg = sprintf('Nouveau plan de cours soumis : « %s ».', $topic);
        foreach ($reviewers as $row) {
            Notification::send((int) $row['user_id'], $msg, '/lesson-plans/show?id=' . $planId);
        }
    }
}
