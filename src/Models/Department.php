<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use PDO;

/**
 * Modèle de gestion des départements (EF-08).
 * Suppression strictement refusée si le département est référencé par staff ou subjects.
 */
final class Department
{
    /**
     * Retourne tous les départements avec le nombre de membres du personnel et de matières liés.
     *
     * @return list<array<string, mixed>>
     */
    public static function allWithCounts(string $search = ''): array
    {
        $pdo = Database::connection();
        $params = [];
        $where = '';

        $trimmed = trim($search);
        if ($trimmed !== '') {
            $where = 'WHERE d.department_name LIKE :q';
            $params['q'] = '%' . $trimmed . '%';
        }

        $stmt = $pdo->prepare(
            "SELECT d.department_id,
                    d.department_name,
                    (SELECT COUNT(*) FROM staff s WHERE s.department_id = d.department_id) AS staff_count,
                    (SELECT COUNT(*) FROM staff s WHERE s.department_id = d.department_id AND s.status = 'actif') AS active_staff_count,
                    (SELECT COUNT(*) FROM subjects sub WHERE sub.department_id = d.department_id) AS subject_count
             FROM departments d
             {$where}
             ORDER BY d.department_name ASC"
        );
        $stmt->execute($params);

        /** @var list<array<string, mixed>> $rows */
        $rows = $stmt->fetchAll();
        return $rows;
    }

    /**
     * Recherche un département par identifiant.
     *
     * @return array<string, mixed>|null
     */
    public static function findById(int $departmentId): ?array
    {
        $pdo = Database::connection();
        $stmt = $pdo->prepare(
            'SELECT department_id, department_name
             FROM departments
             WHERE department_id = :id
             LIMIT 1'
        );
        $stmt->execute(['id' => $departmentId]);
        $row = $stmt->fetch();
        return is_array($row) ? $row : null;
    }

    /**
     * Vérifie l'unicité du nom de département (insensible à la casse).
     */
    public static function nameExists(string $name, int $excludeId = 0): bool
    {
        $pdo = Database::connection();
        $stmt = $pdo->prepare(
            'SELECT 1 FROM departments
             WHERE LOWER(department_name) = LOWER(:name)
               AND department_id <> :exclude_id
             LIMIT 1'
        );
        $stmt->execute([
            'name' => trim($name),
            'exclude_id' => $excludeId,
        ]);

        return $stmt->fetchColumn() !== false;
    }

    /**
     * Compte le nombre d'éléments liés (personnel, matières, tâches) empêchant la suppression.
     *
     * @return array{staff: int, subjects: int, tasks: int, total: int}
     */
    public static function usageCounts(int $departmentId): array
    {
        $pdo = Database::connection();

        $sStmt = $pdo->prepare('SELECT COUNT(*) FROM staff WHERE department_id = :id');
        $sStmt->execute(['id' => $departmentId]);
        $staffCount = (int) $sStmt->fetchColumn();

        $subStmt = $pdo->prepare('SELECT COUNT(*) FROM subjects WHERE department_id = :id');
        $subStmt->execute(['id' => $departmentId]);
        $subjectCount = (int) $subStmt->fetchColumn();

        $tStmt = $pdo->prepare('SELECT COUNT(*) FROM tasks WHERE department_id = :id');
        $tStmt->execute(['id' => $departmentId]);
        $taskCount = (int) $tStmt->fetchColumn();

        return [
            'staff' => $staffCount,
            'subjects' => $subjectCount,
            'tasks' => $taskCount,
            'total' => $staffCount + $subjectCount + $taskCount,
        ];
    }

    public static function create(string $name): int
    {
        $pdo = Database::connection();
        $stmt = $pdo->prepare(
            'INSERT INTO departments (department_name) VALUES (:name)'
        );
        $stmt->execute(['name' => trim($name)]);
        return (int) $pdo->lastInsertId();
    }

    public static function update(int $departmentId, string $name): void
    {
        $pdo = Database::connection();
        $stmt = $pdo->prepare(
            'UPDATE departments
             SET department_name = :name
             WHERE department_id = :id'
        );
        $stmt->execute([
            'name' => trim($name),
            'id' => $departmentId,
        ]);
    }

    /**
     * Supprime uniquement un département non utilisé (EF-08).
     * Retourne false s'il est encore référencé.
     */
    public static function deleteIfUnused(int $departmentId): bool
    {
        $usage = self::usageCounts($departmentId);
        if ($usage['total'] > 0) {
            return false;
        }

        $pdo = Database::connection();
        $stmt = $pdo->prepare('DELETE FROM departments WHERE department_id = :id');
        $stmt->execute(['id' => $departmentId]);
        return $stmt->rowCount() > 0;
    }

    /**
     * Liste simple pour les menus déroulants.
     *
     * @return list<array{department_id: int, department_name: string}>
     */
    public static function options(): array
    {
        $pdo = Database::connection();
        $stmt = $pdo->query('SELECT department_id, department_name FROM departments ORDER BY department_name ASC');
        /** @var list<array{department_id: int, department_name: string}> $rows */
        $rows = $stmt->fetchAll();
        return $rows;
    }

    /**
     * Validation pure du nom de département (testable sans base de données).
     *
     * @return list<string>
     */
    public static function validateName(string $name): array
    {
        $trimmed = trim($name);
        if ($trimmed === '') {
            return ['Le nom du département est obligatoire.'];
        }
        if (mb_strlen($trimmed, 'UTF-8') < 2) {
            return ['Le nom du département doit contenir au moins 2 caractères.'];
        }
        if (mb_strlen($trimmed, 'UTF-8') > 120) {
            return ['Le nom du département ne doit pas dépasser 120 caractères.'];
        }
        return [];
    }
}
