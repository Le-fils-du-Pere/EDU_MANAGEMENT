<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use PDO;
use PDOException;
use RuntimeException;
use Throwable;

/**
 * Modèle PDO du suivi des tâches (EF-17 à EF-22).
 *
 * Implémente strictement le tableau des transitions de la section 3.4
 * du dossier de conception technique :
 * - a_faire   -> en_cours  : responsable
 * - en_cours  -> terminee  : responsable
 * - terminee  -> validee   : créateur ou admin
 * - terminee  -> en_cours  : créateur ou admin (commentaire obligatoire)
 * - a_faire / en_cours -> annulee : créateur ou admin
 */
final class Task
{
    public const PER_PAGE = 25;
    public const MAX_TEXT_LENGTH = 5000;

    /** @var list<string> */
    public const STATUSES = ['a_faire', 'en_cours', 'terminee', 'validee', 'annulee'];

    /** @var list<string> */
    public const OPEN_STATUSES = ['a_faire', 'en_cours'];

    /** @var list<string> */
    public const PRIORITIES = ['basse', 'normale', 'haute', 'urgente'];

    /** @var array<string, string> */
    public const STATUS_LABELS = [
        'a_faire' => 'À faire',
        'en_cours' => 'En cours',
        'terminee' => 'Terminée',
        'validee' => 'Validée',
        'annulee' => 'Annulée',
    ];

    /** @var array<string, string> */
    public const PRIORITY_LABELS = [
        'basse' => 'Basse',
        'normale' => 'Normale',
        'haute' => 'Haute',
        'urgente' => 'Urgente',
    ];

    /**
     * Règle métier EF-21 : échéance passée et statut a_faire ou en_cours.
     */
    public static function isOverdue(string $dueDate, string $status, ?string $today = null): bool
    {
        if (!in_array($status, ['a_faire', 'en_cours'], true)) {
            return false;
        }
        $ref = $today ?? date('Y-m-d');
        return $dueDate !== '' && $dueDate < $ref;
    }

    public static function statusLabel(string $status): string
    {
        return self::STATUS_LABELS[$status] ?? 'Inconnu';
    }

    public static function priorityLabel(string $priority): string
    {
        return self::PRIORITY_LABELS[$priority] ?? 'Normale';
    }

    /**
     * Indique si un rôle peut créer et attribuer de nouvelles tâches (matrice SRS).
     */
    public static function canCreate(string $role, bool $isCoordinator): bool
    {
        $upper = strtoupper($role);
        return $upper === 'ADMIN' || $upper === 'ADMINISTRATIF' || ($upper === 'PEDAGOGIQUE' && $isCoordinator);
    }

    /**
     * Un coordinateur n'attribue des tâches que dans son département (matrice SRS : « G (département) »).
     */
    public static function canAssign(string $role, bool $isCoordinator, ?int $actorDepartmentId, int $assigneeDepartmentId): bool
    {
        if (strtoupper($role) === 'PEDAGOGIQUE') {
            return $isCoordinator && $actorDepartmentId !== null && $actorDepartmentId > 0
                && $actorDepartmentId === $assigneeDepartmentId;
        }

        return self::canCreate($role, $isCoordinator);
    }

    /**
     * Calcule l'avancement à enregistrer (EF-19).
     * Il est figé hors des statuts a_faire et en_cours, et réservé au responsable ou à l'administrateur.
     */
    public static function resolveProgress(
        string $fromStatus,
        string $toStatus,
        int $current,
        int $requested,
        bool $isAssigneeOrAdmin
    ): int {
        if (in_array($toStatus, ['terminee', 'validee'], true) && $toStatus !== $fromStatus) {
            return 100;
        }
        if (!$isAssigneeOrAdmin || !in_array($toStatus, ['a_faire', 'en_cours'], true)) {
            return $current;
        }

        return max(0, min(100, $requested));
    }

    /**
     * Destinataires d'une modification (EF-29) : le responsable et le créateur, sauf l'auteur de l'action.
     *
     * @return list<int>
     */
    public static function notificationRecipients(int $actorUserId, int $creatorUserId, ?int $assigneeUserId): array
    {
        return array_values(array_filter(
            array_unique([(int) $assigneeUserId, $creatorUserId]),
            static fn (int $userId): bool => $userId > 0 && $userId !== $actorUserId
        ));
    }

    /**
     * Message envoyé après une modification (EF-29).
     */
    public static function updateMessage(
        string $title,
        string $fromStatus,
        string $toStatus,
        int $fromProgress,
        int $toProgress
    ): string {
        $change = match (true) {
            $fromStatus === 'terminee' && $toStatus === 'en_cours' => 'a été renvoyée en cours, avec un commentaire',
            $fromStatus !== $toStatus => 'est passée au statut « ' . self::statusLabel($toStatus) . ' »',
            $fromProgress !== $toProgress => 'est avancée à ' . $toProgress . ' %',
            default => 'a reçu un nouveau commentaire',
        };

        return 'La tâche « ' . $title . ' » ' . $change . '.';
    }

    /**
     * Vérifie si l'utilisateur a le droit de consulter une tâche donnée (ENF-05, EF-22).
     *
     * @param array<string, mixed> $task
     */
    public static function canView(
        array $task,
        int $actorUserId,
        ?int $actorStaffId,
        string $actorRole,
        bool $actorIsCoordinator,
        ?int $actorDepartmentId
    ): bool {
        $upper = strtoupper($actorRole);
        if ($upper === 'ADMIN') {
            return true;
        }

        $isCreator = (int) ($task['created_by'] ?? 0) === $actorUserId;
        $isAssignee = $actorStaffId !== null && $actorStaffId > 0 && (int) ($task['assigned_to'] ?? 0) === $actorStaffId;

        if ($isCreator || $isAssignee) {
            return true;
        }

        if ($upper === 'PEDAGOGIQUE' && $actorIsCoordinator) {
            $taskDeptId = isset($task['department_id']) ? (int) $task['department_id'] : 0;
            return $actorDepartmentId !== null && $actorDepartmentId > 0 && $taskDeptId === $actorDepartmentId;
        }

        return false;
    }

    /**
     * Vérifie une transition selon la section 3.4 de la conception technique.
     *
     * @return array{allowed: bool, reason: string|null, requires_comment: bool}
     */
    public static function evaluateTransition(
        string $fromStatus,
        string $toStatus,
        bool $isAssignee,
        bool $isCreator,
        bool $isAdmin,
        string $comment = ''
    ): array {
        if (!in_array($fromStatus, self::STATUSES, true) || !in_array($toStatus, self::STATUSES, true)) {
            return ['allowed' => false, 'reason' => 'Statut de tâche invalide.', 'requires_comment' => false];
        }

        if ($fromStatus === $toStatus) {
            return ['allowed' => false, 'reason' => 'Aucun changement de statut demandé.', 'requires_comment' => false];
        }

        $isCreatorOrAdmin = $isCreator || $isAdmin;

        // 1. a_faire -> en_cours (Responsable)
        if ($fromStatus === 'a_faire' && $toStatus === 'en_cours') {
            if (!$isAssignee) {
                return ['allowed' => false, 'reason' => 'Seul le responsable désigné peut démarrer cette tâche.', 'requires_comment' => false];
            }
            return ['allowed' => true, 'reason' => null, 'requires_comment' => false];
        }

        // 2. en_cours -> terminee (Responsable)
        if ($fromStatus === 'en_cours' && $toStatus === 'terminee') {
            if (!$isAssignee) {
                return ['allowed' => false, 'reason' => 'Seul le responsable désigné peut déclarer cette tâche terminée.', 'requires_comment' => false];
            }
            return ['allowed' => true, 'reason' => null, 'requires_comment' => false];
        }

        // 3. terminee -> validee (Créateur ou admin)
        if ($fromStatus === 'terminee' && $toStatus === 'validee') {
            if (!$isCreatorOrAdmin) {
                return ['allowed' => false, 'reason' => 'Seul le créateur ou l’administrateur peut valider cette tâche.', 'requires_comment' => false];
            }
            return ['allowed' => true, 'reason' => null, 'requires_comment' => false];
        }

        // 4. terminee -> en_cours (Renvoi : créateur ou admin, commentaire obligatoire)
        if ($fromStatus === 'terminee' && $toStatus === 'en_cours') {
            if (!$isCreatorOrAdmin) {
                return ['allowed' => false, 'reason' => 'Seul le créateur ou l’administrateur peut renvoyer cette tâche en cours.', 'requires_comment' => true];
            }
            if (trim($comment) === '') {
                return ['allowed' => false, 'reason' => 'Un commentaire est obligatoire pour renvoyer une tâche terminée en cours.', 'requires_comment' => true];
            }
            return ['allowed' => true, 'reason' => null, 'requires_comment' => true];
        }

        // 5. a_faire / en_cours -> annulee (Créateur ou admin)
        if (in_array($fromStatus, ['a_faire', 'en_cours'], true) && $toStatus === 'annulee') {
            if (!$isCreatorOrAdmin) {
                return ['allowed' => false, 'reason' => 'Seul le créateur ou l’administrateur peut annuler cette tâche.', 'requires_comment' => false];
            }
            return ['allowed' => true, 'reason' => null, 'requires_comment' => false];
        }

        return [
            'allowed' => false,
            'reason' => sprintf(
                'Transition interdite : impossible de passer de « %s » à « %s ».',
                self::statusLabel($fromStatus),
                self::statusLabel($toStatus)
            ),
            'requires_comment' => false,
        ];
    }

    /**
     * Retourne la liste des statuts cibles possibles pour l'utilisateur courant.
     *
     * @return list<array{status: string, label: string, requires_comment: bool}>
     */
    public static function availableTransitions(
        string $fromStatus,
        bool $isAssignee,
        bool $isCreator,
        bool $isAdmin
    ): array {
        $list = [];
        foreach (self::STATUSES as $target) {
            if ($target === $fromStatus) {
                continue;
            }
            $probe = self::evaluateTransition($fromStatus, $target, $isAssignee, $isCreator, $isAdmin, 'motif-test');
            if ($probe['allowed']) {
                $label = ($fromStatus === 'terminee' && $target === 'en_cours')
                    ? 'Renvoyer en cours (commentaire requis)'
                    : 'Passer à : ' . self::statusLabel($target);
                $list[] = [
                    'status' => $target,
                    'label' => $label,
                    'requires_comment' => $probe['requires_comment'],
                ];
            }
        }

        return $list;
    }

    /**
     * Validation de création d'une tâche (EF-17).
     *
     * @param array{title: string, description: string, assigned_to: int, department_id: int, priority: string, due_date: string} $data
     * @return list<string>
     */
    public static function validateCreate(array $data): array
    {
        $errors = [];

        if (mb_strlen($data['title'], 'UTF-8') < 3) {
            $errors[] = 'Le titre est obligatoire (3 caractères minimum).';
        } elseif (mb_strlen($data['title'], 'UTF-8') > 180) {
            $errors[] = 'Le titre ne doit pas dépasser 180 caractères.';
        }

        if (mb_strlen($data['description'], 'UTF-8') > self::MAX_TEXT_LENGTH) {
            $errors[] = 'La description ne doit pas dépasser 5000 caractères.';
        }

        if ($data['assigned_to'] <= 0) {
            $errors[] = 'Veuillez sélectionner un responsable pour cette tâche.';
        }

        if (!in_array($data['priority'], self::PRIORITIES, true)) {
            $errors[] = 'Priorité invalide.';
        }

        if (!self::isValidIsoDate($data['due_date'])) {
            $errors[] = 'Veuillez saisir une date d’échéance valide (AAAA-MM-JJ).';
        }

        return $errors;
    }

    /**
     * Recherche une tâche détaillée par identifiant.
     *
     * @return array<string, mixed>|null
     */
    public static function findById(int $taskId): ?array
    {
        $pdo = Database::connection();
        $stmt = $pdo->prepare(
            "SELECT t.task_id, t.title, t.description, t.department_id,
                    t.assigned_to, t.created_by, t.priority, t.due_date,
                    t.status, t.progress, t.created_at, t.updated_at,
                    s.name AS assignee_name,
                    au.user_id AS assignee_user_id,
                    cu.username AS creator_username,
                    d.department_name
             FROM tasks t
             INNER JOIN staff s ON s.staff_id = t.assigned_to
             LEFT JOIN users au ON au.staff_id = t.assigned_to
             INNER JOIN users cu ON cu.user_id = t.created_by
             LEFT JOIN departments d ON d.department_id = t.department_id
             WHERE t.task_id = :task_id
             LIMIT 1"
        );
        $stmt->execute(['task_id' => $taskId]);
        $row = $stmt->fetch();

        return $row !== false ? $row : null;
    }

    /**
     * Retourne l'historique horodaté et les commentaires d'une tâche (EF-19).
     *
     * @return list<array<string, mixed>>
     */
    public static function updatesForTask(int $taskId): array
    {
        $pdo = Database::connection();
        $stmt = $pdo->prepare(
            "SELECT tu.update_id, tu.task_id, tu.user_id, tu.old_status, tu.new_status,
                    tu.progress, tu.comment, tu.created_at,
                    u.username AS author_username
             FROM task_updates tu
             INNER JOIN users u ON u.user_id = tu.user_id
             WHERE tu.task_id = :task_id
             ORDER BY tu.created_at DESC, tu.update_id DESC"
        );
        $stmt->execute(['task_id' => $taskId]);

        /** @var list<array<string, mixed>> $rows */
        $rows = $stmt->fetchAll();
        return $rows;
    }

    /**
     * Crée une tâche, son entrée initiale dans task_updates et une notification interne (transaction).
     *
     * @param array{title: string, description: string, assigned_to: int, department_id: int, priority: string, due_date: string} $data
     */
    public static function createTransactional(array $data, int $createdByUserId, ?int $assigneeUserId): int
    {
        $pdo = Database::connection();
        $pdo->beginTransaction();
        try {
            $deptValue = $data['department_id'] > 0 ? $data['department_id'] : null;
            $descValue = $data['description'] !== '' ? $data['description'] : null;

            $stmt = $pdo->prepare(
                "INSERT INTO tasks (title, description, department_id, assigned_to, created_by, priority, due_date, status, progress)
                 VALUES (:title, :description, :department_id, :assigned_to, :created_by, :priority, :due_date, 'a_faire', 0)"
            );
            $stmt->execute([
                'title' => $data['title'],
                'description' => $descValue,
                'department_id' => $deptValue,
                'assigned_to' => $data['assigned_to'],
                'created_by' => $createdByUserId,
                'priority' => $data['priority'],
                'due_date' => $data['due_date'],
            ]);
            $taskId = (int) $pdo->lastInsertId();

            $hist = $pdo->prepare(
                "INSERT INTO task_updates (task_id, user_id, old_status, new_status, progress, comment)
                 VALUES (:task_id, :user_id, 'a_faire', 'a_faire', 0, :comment)"
            );
            $hist->execute([
                'task_id' => $taskId,
                'user_id' => $createdByUserId,
                'comment' => 'Tâche créée et attribuée.',
            ]);

            if ($assigneeUserId !== null && $assigneeUserId > 0 && $assigneeUserId !== $createdByUserId) {
                Notification::send(
                    $assigneeUserId,
                    'Nouvelle tâche attribuée : « ' . $data['title'] . ' ».',
                    '/tasks/show?id=' . $taskId
                );
            }

            $pdo->commit();
            return $taskId;
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw new RuntimeException('Échec de la création de la tâche : ' . $exception->getMessage(), 0, $exception);
        }
    }

    /**
     * Applique un changement de statut, d'avancement et/ou un commentaire dans une transaction.
     *
     * @param list<int> $notifyUserIds
     */
    public static function applyUpdateTransactional(
        int $taskId,
        int $actorUserId,
        string $oldStatus,
        string $newStatus,
        int $progress,
        string $comment,
        array $notifyUserIds,
        string $notificationMessage
    ): void {
        $safeProgress = max(0, min(100, $progress));
        $pdo = Database::connection();
        $pdo->beginTransaction();
        try {
            $lock = $pdo->prepare('SELECT status FROM tasks WHERE task_id = :task_id FOR UPDATE');
            $lock->execute(['task_id' => $taskId]);
            if ($lock->fetchColumn() !== $oldStatus) {
                throw new RuntimeException('Le statut de la tâche a été modifié entre-temps. Rechargez la page.');
            }

            $upd = $pdo->prepare(
                'UPDATE tasks
                 SET status = :new_status,
                     progress = :progress
                 WHERE task_id = :task_id AND status = :expected_old_status'
            );
            $upd->execute([
                'new_status' => $newStatus,
                'progress' => $safeProgress,
                'task_id' => $taskId,
                'expected_old_status' => $oldStatus,
            ]);

            $hist = $pdo->prepare(
                'INSERT INTO task_updates (task_id, user_id, old_status, new_status, progress, comment)
                 VALUES (:task_id, :user_id, :old_status, :new_status, :progress, :comment)'
            );
            $hist->execute([
                'task_id' => $taskId,
                'user_id' => $actorUserId,
                'old_status' => $oldStatus,
                'new_status' => $newStatus,
                'progress' => $safeProgress,
                'comment' => $comment !== '' ? $comment : null,
            ]);

            foreach ($notifyUserIds as $notifyUserId) {
                Notification::send($notifyUserId, $notificationMessage, '/tasks/show?id=' . $taskId);
            }

            $pdo->commit();
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            // Ne jamais transmettre un message SQL à l'utilisateur.
            if ($exception instanceof PDOException) {
                error_log('[Task] ' . $exception->getMessage());
                throw new RuntimeException('La mise à jour n’a pas pu être enregistrée. Réessayez.', 0, $exception);
            }
            throw $exception;
        }
    }

    /**
     * Filtrage strict par rôle (matrice SRS section 3), commun aux listes et aux tableaux de bord.
     *
     * @return array{list<string>, array<string, array{int, int}>}
     */
    private static function scopeConditions(
        int $actorUserId,
        ?int $actorStaffId,
        string $actorRole,
        bool $actorIsCoordinator,
        ?int $actorDepartmentId
    ): array {
        $upper = strtoupper($actorRole);
        $userParam = ['scope_uid' => [$actorUserId, PDO::PARAM_INT]];
        $staffParam = ['scope_sid' => [$actorStaffId ?? 0, PDO::PARAM_INT]];

        if ($upper === 'ADMINISTRATIF') {
            return [['(t.created_by = :scope_uid OR t.assigned_to = :scope_sid)'], $userParam + $staffParam];
        }
        if ($upper === 'PEDAGOGIQUE' && $actorIsCoordinator) {
            return [
                ['(t.created_by = :scope_uid OR t.assigned_to = :scope_sid OR t.department_id = :scope_dept)'],
                $userParam + $staffParam + ['scope_dept' => [$actorDepartmentId ?? 0, PDO::PARAM_INT]],
            ];
        }
        if ($upper === 'PEDAGOGIQUE') {
            return [['t.assigned_to = :scope_sid'], $staffParam];
        }

        return [[], []];
    }

    /**
     * Nombre de tâches visibles par statut (EF-30), éventuellement pour un seul responsable.
     *
     * @return array<string, int>
     */
    public static function countByStatus(
        int $assignedTo,
        int $actorUserId,
        ?int $actorStaffId,
        string $actorRole,
        bool $actorIsCoordinator,
        ?int $actorDepartmentId
    ): array {
        [$conditions, $params] = self::scopeConditions(
            $actorUserId,
            $actorStaffId,
            $actorRole,
            $actorIsCoordinator,
            $actorDepartmentId
        );
        if ($assignedTo > 0) {
            $conditions[] = 't.assigned_to = :assigned_to';
            $params['assigned_to'] = [$assignedTo, PDO::PARAM_INT];
        }
        $where = $conditions !== [] ? 'WHERE ' . implode(' AND ', $conditions) : '';

        $stmt = Database::connection()->prepare("SELECT t.status, COUNT(*) FROM tasks t {$where} GROUP BY t.status");
        foreach ($params as $key => [$val, $type]) {
            $stmt->bindValue(':' . $key, $val, $type);
        }
        $stmt->execute();

        return array_map('intval', array_replace(
            array_fill_keys(self::STATUSES, 0),
            $stmt->fetchAll(PDO::FETCH_KEY_PAIR)
        ));
    }

    /**
     * Tâches visibles dont l'échéance est dans la période, sans pagination (rapport EF-31).
     *
     * @return list<array<string, mixed>>
     */
    public static function listDueBetween(
        string $from,
        string $to,
        int $departmentId,
        int $actorUserId,
        ?int $actorStaffId,
        string $actorRole,
        bool $actorIsCoordinator,
        ?int $actorDepartmentId
    ): array {
        [$conditions, $params] = self::scopeConditions(
            $actorUserId,
            $actorStaffId,
            $actorRole,
            $actorIsCoordinator,
            $actorDepartmentId
        );
        $conditions[] = 't.due_date BETWEEN :due_from AND :due_to';
        $params['due_from'] = [$from, PDO::PARAM_STR];
        $params['due_to'] = [$to, PDO::PARAM_STR];
        if ($departmentId > 0) {
            $conditions[] = 't.department_id = :department_id';
            $params['department_id'] = [$departmentId, PDO::PARAM_INT];
        }

        $stmt = Database::connection()->prepare(
            'SELECT t.title, t.priority, t.due_date, t.status, t.progress, s.name AS assignee_name, d.department_name
             FROM tasks t
             INNER JOIN staff s ON s.staff_id = t.assigned_to
             LEFT JOIN departments d ON d.department_id = t.department_id
             WHERE ' . implode(' AND ', $conditions) . '
             ORDER BY t.due_date, t.task_id'
        );
        foreach ($params as $key => [$val, $type]) {
            $stmt->bindValue(':' . $key, $val, $type);
        }
        $stmt->execute();

        /** @var list<array<string, mixed>> $rows */
        $rows = $stmt->fetchAll();
        return $rows;
    }

    /**
     * Liste paginée (25 par page) filtrée selon les droits et critères EF-22.
     *
     * @param array{status?: string, assigned_to?: int, department_id?: int, priority?: string, from?: string, to?: string, overdue?: bool} $filters
     * @return array{rows: list<array<string, mixed>>, total: int, page: int, pages: int}
     */
    public static function listPaginated(
        array $filters,
        int $page,
        int $actorUserId,
        ?int $actorStaffId,
        string $actorRole,
        bool $actorIsCoordinator,
        ?int $actorDepartmentId
    ): array {
        $pdo = Database::connection();
        $page = max(1, $page);
        [$conditions, $params] = self::scopeConditions(
            $actorUserId,
            $actorStaffId,
            $actorRole,
            $actorIsCoordinator,
            $actorDepartmentId
        );

        $status = trim((string) ($filters['status'] ?? ''));
        if ($status !== '' && in_array($status, self::STATUSES, true)) {
            $conditions[] = 't.status = :status';
            $params['status'] = [$status, PDO::PARAM_STR];
        }

        $assignedTo = (int) ($filters['assigned_to'] ?? 0);
        if ($assignedTo > 0) {
            $conditions[] = 't.assigned_to = :assigned_to';
            $params['assigned_to'] = [$assignedTo, PDO::PARAM_INT];
        }

        $departmentId = (int) ($filters['department_id'] ?? 0);
        if ($departmentId > 0) {
            $conditions[] = 't.department_id = :department_id';
            $params['department_id'] = [$departmentId, PDO::PARAM_INT];
        }

        $priority = trim((string) ($filters['priority'] ?? ''));
        if ($priority !== '' && in_array($priority, self::PRIORITIES, true)) {
            $conditions[] = 't.priority = :priority';
            $params['priority'] = [$priority, PDO::PARAM_STR];
        }

        $from = trim((string) ($filters['from'] ?? ''));
        if (self::isValidIsoDate($from)) {
            $conditions[] = 't.due_date >= :due_from';
            $params['due_from'] = [$from, PDO::PARAM_STR];
        }

        $to = trim((string) ($filters['to'] ?? ''));
        if (self::isValidIsoDate($to)) {
            $conditions[] = 't.due_date <= :due_to';
            $params['due_to'] = [$to, PDO::PARAM_STR];
        }

        if (!empty($filters['overdue'])) {
            $conditions[] = "t.due_date < :today_overdue AND t.status IN ('a_faire', 'en_cours')";
            $params['today_overdue'] = [date('Y-m-d'), PDO::PARAM_STR];
        }

        $where = $conditions !== [] ? 'WHERE ' . implode(' AND ', $conditions) : '';

        $countStmt = $pdo->prepare("SELECT COUNT(*) FROM tasks t {$where}");
        foreach ($params as $key => [$val, $type]) {
            $countStmt->bindValue(':' . $key, $val, $type);
        }
        $countStmt->execute();
        $total = (int) $countStmt->fetchColumn();
        $pages = max(1, (int) ceil($total / self::PER_PAGE));
        $page = min($page, $pages);
        $offset = ($page - 1) * self::PER_PAGE;

        $stmt = $pdo->prepare(
            "SELECT t.task_id, t.title, t.department_id, t.assigned_to, t.created_by,
                    t.priority, t.due_date, t.status, t.progress,
                    s.name AS assignee_name,
                    cu.username AS creator_username,
                    d.department_name
             FROM tasks t
             INNER JOIN staff s ON s.staff_id = t.assigned_to
             INNER JOIN users cu ON cu.user_id = t.created_by
             LEFT JOIN departments d ON d.department_id = t.department_id
             {$where}
             ORDER BY (t.status IN ('a_faire', 'en_cours') AND t.due_date < :sort_today) DESC,
                      FIELD(t.status, 'a_faire', 'en_cours', 'terminee', 'validee', 'annulee'),
                      t.due_date ASC,
                      t.task_id DESC
             LIMIT :limit OFFSET :offset"
        );
        foreach ($params as $key => [$val, $type]) {
            $stmt->bindValue(':' . $key, $val, $type);
        }
        $stmt->bindValue(':sort_today', date('Y-m-d'), PDO::PARAM_STR);
        $stmt->bindValue(':limit', self::PER_PAGE, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();

        /** @var list<array<string, mixed>> $rows */
        $rows = $stmt->fetchAll();

        return [
            'rows' => $rows,
            'total' => $total,
            'page' => $page,
            'pages' => $pages,
        ];
    }

    /**
     * Retourne les membres actifs du personnel pour l'attribution et le filtre responsable.
     *
     * @return list<array<string, mixed>>
     */
    public static function staffOptions(): array
    {
        $pdo = Database::connection();
        $stmt = $pdo->query(
            "SELECT s.staff_id, s.name, s.department_id, d.department_name, u.user_id
             FROM staff s
             INNER JOIN departments d ON d.department_id = s.department_id
             LEFT JOIN users u ON u.staff_id = s.staff_id
             WHERE s.status = 'actif'
             ORDER BY s.name ASC"
        );
        /** @var list<array<string, mixed>> $rows */
        $rows = $stmt->fetchAll();
        return $rows;
    }

    private static function isValidIsoDate(string $date): bool
    {
        return is_iso_date($date);
    }
}
