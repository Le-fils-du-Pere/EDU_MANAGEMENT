<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

/**
 * Modèle de gestion des matières par département (EF-23).
 * Unicité : UNIQUE(department_id, subject_name) — pas de doublon dans un même département.
 * Suppression refusée si référencée par teaching_assignments, timetables ou lesson_plans.
 */
final class Subject
{
    public const PER_PAGE = 25;

    /**
     * Validation pure des champs d'une matière (testable sans base de données).
     *
     * @return list<string>
     */
    public static function validate(string $name, int $departmentId): array
    {
        $errors = [];
        $trimmed = trim($name);

        if ($trimmed === '') {
            $errors[] = 'Le nom de la matière est obligatoire.';
        } elseif (mb_strlen($trimmed, 'UTF-8') < 2) {
            $errors[] = 'Le nom de la matière doit contenir au moins 2 caractères.';
        } elseif (mb_strlen($trimmed, 'UTF-8') > 150) {
            $errors[] = 'Le nom de la matière ne doit pas dépasser 150 caractères.';
        }

        if ($departmentId <= 0) {
            $errors[] = 'Le département est obligatoire.';
        }

        return $errors;
    }

    /**
     * Retourne toutes les matières avec leur département et leurs compteurs d'usage.
     *
     * @return list<array<string, mixed>>
     */
    public static function allWithCounts(int $departmentId = 0, string $search = ''): array
    {
        $pdo = Database::connection();
        $clauses = [];
        $params = [];

        if ($departmentId > 0) {
            $clauses[] = 'sub.department_id = :department_id';
            $params['department_id'] = $departmentId;
        }

        $trimmed = trim($search);
        if ($trimmed !== '') {
            $clauses[] = 'sub.subject_name LIKE :search';
            $params['search'] = '%' . $trimmed . '%';
        }

        $where = $clauses !== [] ? 'WHERE ' . implode(' AND ', $clauses) : '';

        $stmt = $pdo->prepare(
            "SELECT sub.subject_id,
                    sub.subject_name,
                    sub.department_id,
                    d.department_name,
                    (SELECT COUNT(*) FROM teaching_assignments ta WHERE ta.subject_id = sub.subject_id) AS assignment_count,
                    (SELECT COUNT(*) FROM timetables tt WHERE tt.subject_id = sub.subject_id) AS timetable_count,
                    (SELECT COUNT(*) FROM lesson_plans lp WHERE lp.subject_id = sub.subject_id) AS plan_count
             FROM subjects sub
             INNER JOIN departments d ON d.department_id = sub.department_id
             {$where}
             ORDER BY d.department_name ASC, sub.subject_name ASC"
        );
        $stmt->execute($params);

        /** @var list<array<string, mixed>> $rows */
        $rows = $stmt->fetchAll();
        return $rows;
    }

    /**
     * Recherche une matière par identifiant.
     *
     * @return array<string, mixed>|null
     */
    public static function findById(int $subjectId): ?array
    {
        $pdo = Database::connection();
        $stmt = $pdo->prepare(
            'SELECT sub.subject_id,
                    sub.subject_name,
                    sub.department_id,
                    d.department_name
             FROM subjects sub
             INNER JOIN departments d ON d.department_id = sub.department_id
             WHERE sub.subject_id = :id
             LIMIT 1'
        );
        $stmt->execute(['id' => $subjectId]);
        $row = $stmt->fetch();
        return is_array($row) ? $row : null;
    }

    /**
     * Vérifie l'unicité (department_id, subject_name) insensible à la casse.
     */
    public static function existsInDepartment(int $departmentId, string $name, int $excludeId = 0): bool
    {
        $pdo = Database::connection();
        $stmt = $pdo->prepare(
            'SELECT 1
             FROM subjects
             WHERE department_id = :department_id
               AND LOWER(subject_name) = LOWER(:name)
               AND subject_id <> :exclude_id
             LIMIT 1'
        );
        $stmt->execute([
            'department_id' => $departmentId,
            'name' => trim($name),
            'exclude_id' => $excludeId,
        ]);

        return $stmt->fetchColumn() !== false;
    }

    /**
     * Compte les enregistrements dépendants bloquant la suppression.
     *
     * @return array{assignments: int, timetables: int, plans: int, total: int}
     */
    public static function usageCounts(int $subjectId): array
    {
        $pdo = Database::connection();

        $aStmt = $pdo->prepare('SELECT COUNT(*) FROM teaching_assignments WHERE subject_id = :id');
        $aStmt->execute(['id' => $subjectId]);
        $assignments = (int) $aStmt->fetchColumn();

        $tStmt = $pdo->prepare('SELECT COUNT(*) FROM timetables WHERE subject_id = :id');
        $tStmt->execute(['id' => $subjectId]);
        $timetables = (int) $tStmt->fetchColumn();

        $pStmt = $pdo->prepare('SELECT COUNT(*) FROM lesson_plans WHERE subject_id = :id');
        $pStmt->execute(['id' => $subjectId]);
        $plans = (int) $pStmt->fetchColumn();

        return [
            'assignments' => $assignments,
            'timetables' => $timetables,
            'plans' => $plans,
            'total' => $assignments + $timetables + $plans,
        ];
    }

    public static function create(string $name, int $departmentId): int
    {
        $pdo = Database::connection();
        $stmt = $pdo->prepare(
            'INSERT INTO subjects (subject_name, department_id)
             VALUES (:name, :department_id)'
        );
        $stmt->execute([
            'name' => trim($name),
            'department_id' => $departmentId,
        ]);
        return (int) $pdo->lastInsertId();
    }

    public static function update(int $subjectId, string $name, int $departmentId): void
    {
        $pdo = Database::connection();
        $stmt = $pdo->prepare(
            'UPDATE subjects
             SET subject_name = :name,
                 department_id = :department_id
             WHERE subject_id = :id'
        );
        $stmt->execute([
            'name' => trim($name),
            'department_id' => $departmentId,
            'id' => $subjectId,
        ]);
    }

    /**
     * Supprime une matière uniquement si elle n'est référencée nulle part.
     */
    public static function deleteIfUnused(int $subjectId): bool
    {
        $usage = self::usageCounts($subjectId);
        if ($usage['total'] > 0) {
            return false;
        }

        $pdo = Database::connection();
        $stmt = $pdo->prepare('DELETE FROM subjects WHERE subject_id = :id');
        $stmt->execute(['id' => $subjectId]);
        return $stmt->rowCount() > 0;
    }

    /**
     * Liste simple pour les formulaires et filtres.
     *
     * @return list<array{subject_id: int, subject_name: string, department_id: int, department_name: string}>
     */
    public static function options(): array
    {
        $pdo = Database::connection();
        $stmt = $pdo->query(
            'SELECT sub.subject_id,
                    sub.subject_name,
                    sub.department_id,
                    d.department_name
             FROM subjects sub
             INNER JOIN departments d ON d.department_id = sub.department_id
             ORDER BY d.department_name ASC, sub.subject_name ASC'
        );
        /** @var list<array{subject_id: int, subject_name: string, department_id: int, department_name: string}> $rows */
        $rows = $stmt->fetchAll();
        return $rows;
    }
}
