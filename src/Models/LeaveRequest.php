<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use PDO;
use PDOException;
use RuntimeException;
use Throwable;

/**
 * Modèle PDO des demandes de congé (EF-14, EF-15, EF-16).
 *
 * Règles garanties :
 * - end_date >= start_date et format calendrier ISO valide.
 * - Aucun chevauchement avec une demande active ('en_attente' ou 'approuve').
 * - Personne ne peut approuver ni refuser sa propre demande (staff_id !== actor_staff_id).
 * - Seul le demandeur peut annuler sa demande, uniquement lorsqu'elle est 'en_attente'.
 * - Chaque décision enregistre decideur, horodatage et notification interne.
 */
final class LeaveRequest
{
    public const PER_PAGE = 25;

    /** @var list<string> */
    public const STATUSES = ['en_attente', 'approuve', 'refuse', 'annule'];

    /** @var list<string> */
    public const ACTIVE_STATUSES = ['en_attente', 'approuve'];

    /** @var array<string, string> */
    public const STATUS_LABELS = [
        'en_attente' => 'En attente',
        'approuve' => 'Approuvé',
        'refuse' => 'Refusé',
        'annule' => 'Annulé',
    ];

    /**
     * Valide la période et le motif d'une demande de congé (EF-14).
     *
     * @return list<string>
     */
    public static function validateRequest(string $rawStart, string $rawEnd, string $rawReason): array
    {
        $errors = [];
        $start = trim($rawStart);
        $end = trim($rawEnd);
        $reason = trim($rawReason);

        $startValid = self::isValidIsoDate($start);
        $endValid = self::isValidIsoDate($end);

        if (!$startValid) {
            $errors[] = 'Veuillez saisir une date de début valide (AAAA-MM-JJ).';
        }
        if (!$endValid) {
            $errors[] = 'Veuillez saisir une date de fin valide (AAAA-MM-JJ).';
        }
        if ($startValid && $endValid && $end < $start) {
            $errors[] = 'La date de fin doit être postérieure ou égale à la date de début.';
        }

        if (mb_strlen($reason, 'UTF-8') < 3) {
            $errors[] = 'Le motif de la demande est obligatoire (3 caractères minimum).';
        } elseif (mb_strlen($reason, 'UTF-8') > 1000) {
            $errors[] = 'Le motif ne doit pas dépasser 1000 caractères.';
        }

        return $errors;
    }

    /**
     * Test pur de chevauchement inclusif entre deux intervalles de dates ISO.
     */
    public static function datesOverlap(string $aStart, string $aEnd, string $bStart, string $bEnd): bool
    {
        return $aStart <= $bEnd && $aEnd >= $bStart;
    }

    /**
     * Vérifie si un utilisateur peut prendre une décision sur une demande donnée (EF-15).
     * Personne ne décide de sa propre demande.
     */
    public static function canDecide(int $requestStaffId, ?int $actorStaffId, string $status): bool
    {
        if ($status !== 'en_attente') {
            return false;
        }
        if ($actorStaffId !== null && $actorStaffId > 0 && $actorStaffId === $requestStaffId) {
            return false;
        }

        return true;
    }

    /**
     * Vérifie si un utilisateur peut annuler une demande (EF-16).
     */
    public static function canCancel(int $requestStaffId, ?int $actorStaffId, string $status): bool
    {
        return $status === 'en_attente'
            && $actorStaffId !== null
            && $actorStaffId > 0
            && $actorStaffId === $requestStaffId;
    }

    public static function statusLabel(string $status): string
    {
        return self::STATUS_LABELS[$status] ?? 'Inconnu';
    }

    /**
     * Recherche une demande par son identifiant avec informations du personnel et du décideur.
     *
     * @return array<string, mixed>|null
     */
    public static function findById(int $leaveId): ?array
    {
        $pdo = Database::connection();
        $stmt = $pdo->prepare(
            "SELECT l.leave_id, l.staff_id, l.start_date, l.end_date, l.reason,
                    l.status, l.decided_by, l.decided_at,
                    s.name AS staff_name, d.department_name,
                    du.username AS decided_by_username,
                    su.user_id AS applicant_user_id
             FROM leave_requests l
             INNER JOIN staff s ON s.staff_id = l.staff_id
             INNER JOIN departments d ON d.department_id = s.department_id
             LEFT JOIN users du ON du.user_id = l.decided_by
             LEFT JOIN users su ON su.staff_id = l.staff_id
             WHERE l.leave_id = :leave_id
             LIMIT 1"
        );
        $stmt->execute(['leave_id' => $leaveId]);
        $row = $stmt->fetch();

        return $row !== false ? $row : null;
    }

    /**
     * Vérifie l'existence d'un chevauchement avec une demande active ('en_attente' ou 'approuve').
     */
    public static function hasOverlap(
        int $staffId,
        string $startDate,
        string $endDate,
        int $excludeLeaveId = 0
    ): bool {
        $pdo = Database::connection();
        $stmt = $pdo->prepare(
            "SELECT COUNT(*)
             FROM leave_requests
             WHERE staff_id = :staff_id
               AND status IN ('en_attente', 'approuve')
               AND start_date <= :end_date
               AND end_date >= :start_date
               AND leave_id <> :exclude_id"
        );
        $stmt->execute([
            'staff_id' => $staffId,
            'start_date' => $startDate,
            'end_date' => $endDate,
            'exclude_id' => $excludeLeaveId,
        ]);

        return (int) $stmt->fetchColumn() > 0;
    }

    /**
     * Crée la demande si aucune demande active ne la chevauche, sinon retourne null.
     * Le dossier est verrouillé : deux envois simultanés ne créent pas deux demandes.
     */
    public static function createIfFree(int $staffId, string $startDate, string $endDate, string $reason): ?int
    {
        $pdo = Database::connection();
        $pdo->beginTransaction();
        try {
            $lock = $pdo->prepare('SELECT staff_id FROM staff WHERE staff_id = :staff_id FOR UPDATE');
            $lock->execute(['staff_id' => $staffId]);
            $leaveId = self::hasOverlap($staffId, $startDate, $endDate)
                ? null
                : self::insert($pdo, $staffId, $startDate, $endDate, $reason);
            $pdo->commit();
            return $leaveId;
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $exception;
        }
    }

    private static function insert(PDO $pdo, int $staffId, string $startDate, string $endDate, string $reason): int
    {
        $stmt = $pdo->prepare(
            "INSERT INTO leave_requests (staff_id, start_date, end_date, reason, status)
             VALUES (:staff_id, :start_date, :end_date, :reason, 'en_attente')"
        );
        $stmt->execute([
            'staff_id' => $staffId,
            'start_date' => $startDate,
            'end_date' => $endDate,
            'reason' => $reason,
        ]);

        return (int) $pdo->lastInsertId();
    }

    /**
     * Approuve ou refuse une demande en attente et notifie le demandeur (transaction atomique).
     */
    public static function decideTransactional(
        int $leaveId,
        string $decision,
        int $decidedByUserId,
        ?int $applicantUserId,
        string $startDate,
        string $endDate
    ): void {
        if (!in_array($decision, ['approuve', 'refuse'], true)) {
            throw new RuntimeException('Décision de congé invalide.');
        }

        $pdo = Database::connection();
        $pdo->beginTransaction();
        try {
            $update = $pdo->prepare(
                "UPDATE leave_requests
                 SET status = :status,
                     decided_by = :decided_by,
                     decided_at = :decided_at
                 WHERE leave_id = :leave_id AND status = 'en_attente'"
            );
            $update->execute([
                'status' => $decision,
                'decided_by' => $decidedByUserId,
                'decided_at' => date('Y-m-d H:i:s'),
                'leave_id' => $leaveId,
            ]);

            if ($update->rowCount() !== 1) {
                throw new RuntimeException('Cette demande n’est plus en attente de décision.');
            }

            if ($applicantUserId !== null && $applicantUserId > 0) {
                $label = $decision === 'approuve' ? 'approuvée' : 'refusée';
                Notification::send(
                    $applicantUserId,
                    sprintf('Votre demande de congé du %s au %s a été %s.', $startDate, $endDate, $label),
                    '/leaves'
                );
            }

            $pdo->commit();
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            // Ne jamais transmettre un message SQL à l'utilisateur.
            if ($exception instanceof PDOException) {
                error_log('[LeaveRequest] ' . $exception->getMessage());
                throw new RuntimeException('La décision n’a pas pu être enregistrée. Réessayez.', 0, $exception);
            }
            throw $exception;
        }
    }

    /**
     * Annule la propre demande en attente de l'agent (EF-16).
     */
    public static function cancelOwn(int $leaveId, int $staffId): bool
    {
        $pdo = Database::connection();
        $stmt = $pdo->prepare(
            "UPDATE leave_requests
             SET status = 'annule'
             WHERE leave_id = :leave_id
               AND staff_id = :staff_id
               AND status = 'en_attente'"
        );
        $stmt->execute([
            'leave_id' => $leaveId,
            'staff_id' => $staffId,
        ]);

        return $stmt->rowCount() === 1;
    }

    /**
     * Liste paginée (25 par page) des demandes de congé.
     *
     * @param array{status?: string, department_id?: int} $filters
     * @return array{rows: list<array<string, mixed>>, total: int, page: int, pages: int}
     */
    public static function listPaginated(
        array $filters = [],
        int $page = 1,
        ?int $restrictToStaffId = null
    ): array {
        $pdo = Database::connection();
        $page = max(1, $page);
        $conditions = [];
        $params = [];

        if ($restrictToStaffId !== null) {
            $conditions[] = 'l.staff_id = :own_staff_id';
            $params['own_staff_id'] = [$restrictToStaffId, PDO::PARAM_INT];
        }

        $status = trim((string) ($filters['status'] ?? ''));
        if ($status !== '' && in_array($status, self::STATUSES, true)) {
            $conditions[] = 'l.status = :status';
            $params['status'] = [$status, PDO::PARAM_STR];
        }

        $departmentId = (int) ($filters['department_id'] ?? 0);
        if ($departmentId > 0) {
            $conditions[] = 's.department_id = :department_id';
            $params['department_id'] = [$departmentId, PDO::PARAM_INT];
        }

        $where = $conditions !== [] ? 'WHERE ' . implode(' AND ', $conditions) : '';

        $countStmt = $pdo->prepare(
            "SELECT COUNT(*)
             FROM leave_requests l
             INNER JOIN staff s ON s.staff_id = l.staff_id
             {$where}"
        );
        foreach ($params as $key => [$val, $type]) {
            $countStmt->bindValue(':' . $key, $val, $type);
        }
        $countStmt->execute();
        $total = (int) $countStmt->fetchColumn();
        $pages = max(1, (int) ceil($total / self::PER_PAGE));
        $page = min($page, $pages);
        $offset = ($page - 1) * self::PER_PAGE;

        $stmt = $pdo->prepare(
            "SELECT l.leave_id, l.staff_id, l.start_date, l.end_date, l.reason,
                    l.status, l.decided_by, l.decided_at,
                    s.name AS staff_name, d.department_name,
                    du.username AS decided_by_username
             FROM leave_requests l
             INNER JOIN staff s ON s.staff_id = l.staff_id
             INNER JOIN departments d ON d.department_id = s.department_id
             LEFT JOIN users du ON du.user_id = l.decided_by
             {$where}
             ORDER BY (l.status = 'en_attente') DESC, l.start_date DESC, l.leave_id DESC
             LIMIT :limit OFFSET :offset"
        );
        foreach ($params as $key => [$val, $type]) {
            $stmt->bindValue(':' . $key, $val, $type);
        }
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

    private static function isValidIsoDate(string $date): bool
    {
        return is_iso_date($date);
    }
}
