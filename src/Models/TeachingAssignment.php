<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

/**
 * Modèle de gestion des affectations d'enseignement (EF-24).
 * Unicité : UNIQUE(staff_id, subject_id, class_label) — pas d'affectation en double.
 * Suppression bloquée si un créneau d'emploi du temps utilise ce triplet.
 */
final class TeachingAssignment
{
    public const PER_PAGE = 25;

    /**
     * Normalise un libellé de classe (espaces nettoyés).
     */
    public static function normalizeClassLabel(string $classLabel): string
    {
        $collapsed = preg_replace('/\s+/', ' ', trim($classLabel));
        return is_string($collapsed) ? $collapsed : trim($classLabel);
    }

    /**
     * Validation pure des champs d'une affectation (testable sans base de données).
     *
     * @return list<string>
     */
    public static function validate(int $staffId, int $subjectId, string $classLabel): array
    {
        $errors = [];

        if ($staffId <= 0) {
            $errors[] = 'L’enseignant est obligatoire.';
        }

        if ($subjectId <= 0) {
            $errors[] = 'La matière est obligatoire.';
        }

        $cleanClass = self::normalizeClassLabel($classLabel);
        if ($cleanClass === '') {
            $errors[] = 'Le libellé de la classe est obligatoire.';
        } elseif (mb_strlen($cleanClass, 'UTF-8') < 2) {
            $errors[] = 'Le libellé de la classe doit contenir au moins 2 caractères.';
        } elseif (mb_strlen($cleanClass, 'UTF-8') > 80) {
            $errors[] = 'Le libellé de la classe ne doit pas dépasser 80 caractères.';
        }

        return $errors;
    }

    /**
     * Vérifie si le triplet (staff_id, subject_id, class_label) existe déjà (insensible à la casse).
     */
    public static function existsDuplicate(int $staffId, int $subjectId, string $classLabel): bool
    {
        $pdo = Database::connection();
        $stmt = $pdo->prepare(
            'SELECT 1
             FROM teaching_assignments
             WHERE staff_id = :staff_id
               AND subject_id = :subject_id
               AND LOWER(class_label) = LOWER(:class_label)
             LIMIT 1'
        );
        $stmt->execute([
            'staff_id' => $staffId,
            'subject_id' => $subjectId,
            'class_label' => self::normalizeClassLabel($classLabel),
        ]);

        return $stmt->fetchColumn() !== false;
    }

    /**
     * Créneau planifié sans affectation correspondante (enseignant, matière, classe) :
     * seul l'administrateur peut passer outre, avec un avertissement.
     */
    public static function canPlanSlot(bool $assigned, string $role): bool
    {
        return $assigned || $role === 'ADMIN';
    }

    /**
     * Compte les créneaux d'emploi du temps rattachés au même triplet enseignant / matière / classe.
     */
    public static function timetableCountFor(int $staffId, int $subjectId, string $classLabel): int
    {
        $pdo = Database::connection();
        $stmt = $pdo->prepare(
            'SELECT COUNT(*)
             FROM timetables
             WHERE staff_id = :staff_id
               AND subject_id = :subject_id
               AND LOWER(class_label) = LOWER(:class_label)'
        );
        $stmt->execute([
            'staff_id' => $staffId,
            'subject_id' => $subjectId,
            'class_label' => self::normalizeClassLabel($classLabel),
        ]);

        return (int) $stmt->fetchColumn();
    }

    /**
     * Liste filtrée et paginée par 25 des affectations d'enseignement.
     *
     * @param array<string, mixed> $filters
     * @return array{rows: list<array<string, mixed>>, total: int, page: int, pages: int}
     */
    public static function listPaginated(array $filters, int $page = 1): array
    {
        $pdo = Database::connection();
        $clauses = [];
        $params = [];

        $departmentId = (int) ($filters['department_id'] ?? 0);
        if ($departmentId > 0) {
            $clauses[] = 'sub.department_id = :department_id';
            $params['department_id'] = $departmentId;
        }

        $subjectId = (int) ($filters['subject_id'] ?? 0);
        if ($subjectId > 0) {
            $clauses[] = 'ta.subject_id = :subject_id';
            $params['subject_id'] = $subjectId;
        }

        $staffId = (int) ($filters['staff_id'] ?? 0);
        if ($staffId > 0) {
            $clauses[] = 'ta.staff_id = :staff_id';
            $params['staff_id'] = $staffId;
        }

        $classLabel = trim((string) ($filters['class_label'] ?? ''));
        if ($classLabel !== '') {
            $clauses[] = 'ta.class_label LIKE :class_label';
            $params['class_label'] = '%' . $classLabel . '%';
        }

        $where = $clauses !== [] ? 'WHERE ' . implode(' AND ', $clauses) : '';

        $countStmt = $pdo->prepare(
            "SELECT COUNT(*)
             FROM teaching_assignments ta
             INNER JOIN subjects sub ON sub.subject_id = ta.subject_id
             INNER JOIN staff s ON s.staff_id = ta.staff_id
             {$where}"
        );
        $countStmt->execute($params);
        $total = (int) $countStmt->fetchColumn();

        $pages = max(1, (int) ceil($total / self::PER_PAGE));
        $currentPage = max(1, min($page, $pages));
        $offset = ($currentPage - 1) * self::PER_PAGE;

        $sql = "SELECT ta.assignment_id,
                       ta.staff_id,
                       ta.subject_id,
                       ta.class_label,
                       s.name AS staff_name,
                       s.position AS staff_position,
                       s.status AS staff_status,
                       sub.subject_name,
                       sub.department_id,
                       d.department_name,
                       (SELECT COUNT(*)
                        FROM timetables tt
                        WHERE tt.staff_id = ta.staff_id
                          AND tt.subject_id = ta.subject_id
                          AND LOWER(tt.class_label) = LOWER(ta.class_label)) AS timetable_count
                FROM teaching_assignments ta
                INNER JOIN staff s ON s.staff_id = ta.staff_id
                INNER JOIN subjects sub ON sub.subject_id = ta.subject_id
                INNER JOIN departments d ON d.department_id = sub.department_id
                {$where}
                ORDER BY d.department_name ASC, sub.subject_name ASC, ta.class_label ASC, s.name ASC
                LIMIT " . self::PER_PAGE . ' OFFSET ' . $offset;

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);

        /** @var list<array<string, mixed>> $rows */
        $rows = $stmt->fetchAll();

        return [
            'rows' => $rows,
            'total' => $total,
            'page' => $currentPage,
            'pages' => $pages,
        ];
    }

    /**
     * Recherche une affectation par identifiant.
     *
     * @return array<string, mixed>|null
     */
    public static function findById(int $assignmentId): ?array
    {
        $pdo = Database::connection();
        $stmt = $pdo->prepare(
            'SELECT ta.assignment_id,
                    ta.staff_id,
                    ta.subject_id,
                    ta.class_label,
                    s.name AS staff_name,
                    sub.subject_name,
                    d.department_name
             FROM teaching_assignments ta
             INNER JOIN staff s ON s.staff_id = ta.staff_id
             INNER JOIN subjects sub ON sub.subject_id = ta.subject_id
             INNER JOIN departments d ON d.department_id = sub.department_id
             WHERE ta.assignment_id = :id
             LIMIT 1'
        );
        $stmt->execute(['id' => $assignmentId]);
        $row = $stmt->fetch();
        return is_array($row) ? $row : null;
    }

    public static function create(int $staffId, int $subjectId, string $classLabel): int
    {
        $pdo = Database::connection();
        $stmt = $pdo->prepare(
            'INSERT INTO teaching_assignments (staff_id, subject_id, class_label)
             VALUES (:staff_id, :subject_id, :class_label)'
        );
        $stmt->execute([
            'staff_id' => $staffId,
            'subject_id' => $subjectId,
            'class_label' => self::normalizeClassLabel($classLabel),
        ]);
        return (int) $pdo->lastInsertId();
    }

    /**
     * Supprime une affectation uniquement si aucun créneau d'emploi du temps ne s'y rattache.
     */
    public static function deleteIfUnused(int $assignmentId): bool
    {
        $row = self::findById($assignmentId);
        if ($row === null) {
            return false;
        }

        if (self::timetableCountFor((int) $row['staff_id'], (int) $row['subject_id'], (string) $row['class_label']) > 0) {
            return false;
        }

        $pdo = Database::connection();
        $stmt = $pdo->prepare('DELETE FROM teaching_assignments WHERE assignment_id = :id');
        $stmt->execute(['id' => $assignmentId]);
        return $stmt->rowCount() > 0;
    }

    /**
     * Membres actifs du personnel éligibles à une affectation.
     *
     * @return list<array{staff_id: int, name: string, position: string, department_name: string}>
     */
    public static function activeStaffOptions(): array
    {
        $pdo = Database::connection();
        $stmt = $pdo->query(
            "SELECT s.staff_id,
                    s.name,
                    s.position,
                    d.department_name
             FROM staff s
             INNER JOIN departments d ON d.department_id = s.department_id
             WHERE s.status = 'actif'
             ORDER BY s.name ASC"
        );
        /** @var list<array{staff_id: int, name: string, position: string, department_name: string}> $rows */
        $rows = $stmt->fetchAll();
        return $rows;
    }

    /**
     * Liste des classes existantes pour filtrer rapidement.
     *
     * @return list<string>
     */
    public static function distinctClasses(): array
    {
        $pdo = Database::connection();
        $stmt = $pdo->query('SELECT DISTINCT class_label FROM teaching_assignments ORDER BY class_label ASC');
        $rows = $stmt->fetchAll(\PDO::FETCH_COLUMN);
        return array_values(array_map('strval', $rows));
    }
}
