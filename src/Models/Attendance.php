<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use PDO;
use RuntimeException;
use Throwable;

/**
 * Modèle PDO des présences quotidiennes (EF-12, EF-13).
 *
 * Règles garanties :
 * - Une seule ligne par (staff_id, date) via UNIQUE KEY + INSERT ... ON DUPLICATE KEY UPDATE.
 * - Aucune date future autorisée (comparaison stricte YYYY-MM-DD <= date du jour).
 * - Saisie groupée par date et département exécutée dans une transaction PDO atomique.
 * - Personne ne saisit ni ne corrige sa propre présence, sauf la direction (ADMIN).
 * - Toute création ou correction est journalisée dans audit_log.
 */
final class Attendance
{
    public const PER_PAGE = 25;

    /** @var list<string> */
    public const STATUSES = ['present', 'absent', 'retard', 'excuse'];

    /** @var array<string, string> */
    public const STATUS_LABELS = [
        'present' => 'Présent',
        'absent' => 'Absent',
        'retard' => 'Retard',
        'excuse' => 'Excusé',
    ];

    /**
     * Valide le format ISO YYYY-MM-DD et refuse toute date future (EF-12).
     *
     * @return list<string>
     */
    public static function validateDate(string $rawDate, ?string $today = null): array
    {
        $date = trim($rawDate);
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            return ['Veuillez saisir une date valide au format AAAA-MM-JJ.'];
        }

        [$year, $month, $day] = array_map('intval', explode('-', $date));
        if (!checkdate($month, $day, $year)) {
            return ['La date indiquée n’existe pas dans le calendrier.'];
        }

        $referenceToday = $today ?? date('Y-m-d');
        if ($date > $referenceToday) {
            return ['Impossible d’enregistrer une présence pour une date future.'];
        }

        return [];
    }

    /**
     * Répartition des présences d'une date sur l'effectif actif (EF-30).
     * « non_saisi » compte les personnes sans ligne ; la somme est égale à l'effectif actif.
     *
     * @return array<string, int>
     */
    public static function summaryForDate(string $date): array
    {
        $stmt = Database::connection()->prepare(
            "SELECT COALESCE(a.status, 'non_saisi') AS day_status, COUNT(*)
             FROM staff s
             LEFT JOIN attendance a ON a.staff_id = s.staff_id AND a.date = :date
             WHERE s.status = 'actif'
             GROUP BY day_status"
        );
        $stmt->execute(['date' => $date]);

        return array_map('intval', array_replace(
            array_fill_keys([...self::STATUSES, 'non_saisi'], 0),
            $stmt->fetchAll(PDO::FETCH_KEY_PAIR)
        ));
    }

    /**
     * Vérifie qu'un statut de présence appartient à la liste fermée du schéma.
     */
    public static function isValidStatus(string $status): bool
    {
        return in_array($status, self::STATUSES, true);
    }

    /**
     * Dossier que l'utilisateur ne peut pas saisir lui-même : le sien, sauf pour la direction (ADMIN).
     * Retourne null si aucune ligne ne lui est interdite.
     */
    public static function selfEntryForbiddenId(string $role, ?int $ownStaffId): ?int
    {
        return strtoupper($role) !== 'ADMIN' && $ownStaffId !== null && $ownStaffId > 0 ? $ownStaffId : null;
    }

    /**
     * Valide un lot de lignes soumises pour une saisie groupée.
     *
     * @param array<int|string, array{status?: mixed, note?: mixed}> $entries
     * @return array{errors: list<string>, clean: array<int, array{status: string, note: string}>}
     */
    public static function validateBatchEntries(array $entries): array
    {
        $errors = [];
        $clean = [];

        foreach ($entries as $rawStaffId => $entry) {
            if (!is_numeric($rawStaffId) || (int) $rawStaffId <= 0) {
                $errors[] = 'Identifiant de personnel invalide dans le formulaire.';
                continue;
            }
            $staffId = (int) $rawStaffId;
            $status = trim((string) ($entry['status'] ?? ''));
            $note = trim((string) ($entry['note'] ?? ''));

            if (!self::isValidStatus($status)) {
                $errors[] = sprintf('Statut invalide pour le dossier #%d.', $staffId);
                continue;
            }

            if (mb_strlen($note, 'UTF-8') > 255) {
                $errors[] = sprintf('La note du dossier #%d ne doit pas dépasser 255 caractères.', $staffId);
                continue;
            }

            $clean[$staffId] = [
                'status' => $status,
                'note' => $note,
            ];
        }

        return [
            'errors' => $errors,
            'clean' => $clean,
        ];
    }

    /**
     * Libellé français d'un statut de présence.
     */
    public static function statusLabel(string $status): string
    {
        return self::STATUS_LABELS[$status] ?? 'Inconnu';
    }

    /**
     * Retourne la feuille de présence d'une date et d'un département donnés
     * (tous les agents actifs, complétés par l'éventuelle saisie existante).
     *
     * @return list<array<string, mixed>>
     */
    public static function sheetForDateAndDepartment(string $date, int $departmentId): array
    {
        $pdo = Database::connection();
        $stmt = $pdo->prepare(
            "SELECT s.staff_id, s.name, s.position, d.department_name,
                    a.attendance_id, a.status, a.note, a.recorded_by,
                    u.username AS recorded_by_username
             FROM staff s
             INNER JOIN departments d ON d.department_id = s.department_id
             LEFT JOIN attendance a ON a.staff_id = s.staff_id AND a.date = :att_date
             LEFT JOIN users u ON u.user_id = a.recorded_by
             WHERE s.department_id = :department_id AND s.status = 'actif'
             ORDER BY s.name ASC"
        );
        $stmt->execute([
            'att_date' => $date,
            'department_id' => $departmentId,
        ]);

        /** @var list<array<string, mixed>> $rows */
        $rows = $stmt->fetchAll();
        return $rows;
    }

    /**
     * Enregistre en transaction atomique la saisie groupée (EF-12, EF-13).
     * Utilise INSERT ... ON DUPLICATE KEY UPDATE pour empêcher tout doublon (staff_id, date).
     * Retourne le détail des créations, corrections et lignes inchangées.
     *
     * @param array<int, array{status: string, note: string}> $entries
     * @return array{created: int, updated: int, unchanged: int, changes: list<array{staff_id: int, old_status: string|null, new_status: string, old_note: string, new_note: string}>}
     */
    public static function saveBatchTransactional(
        string $date,
        int $departmentId,
        array $entries,
        int $recordedBy
    ): array {
        $pdo = Database::connection();

        // Vérifie que tous les staff_id soumis appartiennent bien au département actif
        $allowedStmt = $pdo->prepare(
            "SELECT staff_id FROM staff WHERE department_id = :department_id AND status = 'actif'"
        );
        $allowedStmt->execute(['department_id' => $departmentId]);
        /** @var list<int|string> $allowedRaw */
        $allowedRaw = $allowedStmt->fetchAll(PDO::FETCH_COLUMN);
        $allowedIds = array_map('intval', $allowedRaw);
        $allowedMap = array_fill_keys($allowedIds, true);

        $filteredEntries = [];
        foreach ($entries as $staffId => $entry) {
            if (isset($allowedMap[$staffId])) {
                $filteredEntries[$staffId] = $entry;
            }
        }

        if ($filteredEntries === []) {
            return ['created' => 0, 'updated' => 0, 'unchanged' => 0, 'changes' => []];
        }

        $pdo->beginTransaction();
        try {
            $existingStmt = $pdo->prepare(
                'SELECT staff_id, status, note
                 FROM attendance
                 WHERE date = :att_date AND staff_id = :staff_id
                 FOR UPDATE'
            );

            $upsertStmt = $pdo->prepare(
                'INSERT INTO attendance (staff_id, date, status, note, recorded_by)
                 VALUES (:staff_id, :att_date, :status, :note, :recorded_by)
                 ON DUPLICATE KEY UPDATE
                     status = VALUES(status),
                     note = VALUES(note),
                     recorded_by = VALUES(recorded_by)'
            );

            $created = 0;
            $updated = 0;
            $unchanged = 0;
            $changes = [];

            foreach ($filteredEntries as $staffId => $entry) {
                $existingStmt->execute([
                    'att_date' => $date,
                    'staff_id' => $staffId,
                ]);
                $current = $existingStmt->fetch();

                $newStatus = $entry['status'];
                $newNote = $entry['note'];
                $dbNote = $newNote === '' ? null : $newNote;

                if ($current === false) {
                    $upsertStmt->execute([
                        'staff_id' => $staffId,
                        'att_date' => $date,
                        'status' => $newStatus,
                        'note' => $dbNote,
                        'recorded_by' => $recordedBy,
                    ]);
                    $created++;
                    $changes[] = [
                        'staff_id' => $staffId,
                        'old_status' => null,
                        'new_status' => $newStatus,
                        'old_note' => '',
                        'new_note' => $newNote,
                    ];
                    continue;
                }

                $oldStatus = (string) $current['status'];
                $oldNote = (string) ($current['note'] ?? '');

                if ($oldStatus === $newStatus && $oldNote === $newNote) {
                    $unchanged++;
                    continue;
                }

                $upsertStmt->execute([
                    'staff_id' => $staffId,
                    'att_date' => $date,
                    'status' => $newStatus,
                    'note' => $dbNote,
                    'recorded_by' => $recordedBy,
                ]);
                $updated++;
                $changes[] = [
                    'staff_id' => $staffId,
                    'old_status' => $oldStatus,
                    'new_status' => $newStatus,
                    'old_note' => $oldNote,
                    'new_note' => $newNote,
                ];
            }

            // Le journal fait partie de la transaction (conception 3.3, étape 7).
            foreach ($changes as $change) {
                $isCorrection = $change['old_status'] !== null;
                AuditLog::write(
                    $recordedBy,
                    $isCorrection ? 'attendance_updated' : 'attendance_created',
                    'attendance',
                    $change['staff_id'],
                    $isCorrection
                        ? sprintf(
                            'Correction le %s (dossier #%d) : %s -> %s ; observation : « %s » -> « %s ».',
                            $date,
                            $change['staff_id'],
                            (string) $change['old_status'],
                            $change['new_status'],
                            $change['old_note'],
                            $change['new_note']
                        )
                        : sprintf('Saisie le %s (dossier #%d) : %s.', $date, $change['staff_id'], $change['new_status'])
                );
            }

            $pdo->commit();

            return [
                'created' => $created,
                'updated' => $updated,
                'unchanged' => $unchanged,
                'changes' => $changes,
            ];
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw new RuntimeException('Échec de l’enregistrement groupé des présences : ' . $exception->getMessage(), 0, $exception);
        }
    }

    /**
     * Historique paginé des présences (global filtrable ou limité à un staff_id).
     *
     * @param array{staff_id?: int, department_id?: int, status?: string, from?: string, to?: string} $filters
     * @return array{rows: list<array<string, mixed>>, total: int, page: int, pages: int}
     */
    public static function listPaginated(array $filters = [], int $page = 1): array
    {
        $pdo = Database::connection();
        $page = max(1, $page);
        $conditions = [];
        $params = [];

        $staffId = (int) ($filters['staff_id'] ?? 0);
        if ($staffId > 0) {
            $conditions[] = 'a.staff_id = :staff_id';
            $params['staff_id'] = [$staffId, PDO::PARAM_INT];
        }

        $departmentId = (int) ($filters['department_id'] ?? 0);
        if ($departmentId > 0) {
            $conditions[] = 's.department_id = :department_id';
            $params['department_id'] = [$departmentId, PDO::PARAM_INT];
        }

        $status = trim((string) ($filters['status'] ?? ''));
        if ($status !== '' && self::isValidStatus($status)) {
            $conditions[] = 'a.status = :status';
            $params['status'] = [$status, PDO::PARAM_STR];
        }

        $from = trim((string) ($filters['from'] ?? ''));
        if (is_iso_date($from)) {
            $conditions[] = 'a.date >= :date_from';
            $params['date_from'] = [$from, PDO::PARAM_STR];
        }

        $to = trim((string) ($filters['to'] ?? ''));
        if (is_iso_date($to)) {
            $conditions[] = 'a.date <= :date_to';
            $params['date_to'] = [$to, PDO::PARAM_STR];
        }

        $where = $conditions !== [] ? 'WHERE ' . implode(' AND ', $conditions) : '';

        $countStmt = $pdo->prepare(
            "SELECT COUNT(*)
             FROM attendance a
             INNER JOIN staff s ON s.staff_id = a.staff_id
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
            "SELECT a.attendance_id, a.staff_id, a.date, a.status, a.note,
                    s.name AS staff_name, d.department_name,
                    u.username AS recorded_by_username
             FROM attendance a
             INNER JOIN staff s ON s.staff_id = a.staff_id
             INNER JOIN departments d ON d.department_id = s.department_id
             LEFT JOIN users u ON u.user_id = a.recorded_by
             {$where}
             ORDER BY a.date DESC, s.name ASC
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
}
