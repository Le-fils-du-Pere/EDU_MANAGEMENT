<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use PDO;

/**
 * Modèle de gestion des dossiers du personnel (EF-09 à EF-11).
 * Archivage logique via status = 'inactif' (jamais de suppression définitive).
 */
final class Staff
{
    public const PER_PAGE = 25;

    /**
     * Recherche un dossier personnel par identifiant avec son département et son compte éventuel.
     *
     * @return array<string, mixed>|null
     */
    public static function findById(int $staffId): ?array
    {
        $pdo = Database::connection();
        $stmt = $pdo->prepare(
            'SELECT s.staff_id, s.name, s.phone, s.email, s.address, s.position,
                    s.department_id, s.status,
                    d.department_name,
                    u.user_id AS linked_user_id,
                    u.username AS linked_username,
                    u.role AS linked_role,
                    u.status AS linked_user_status
             FROM staff s
             INNER JOIN departments d ON d.department_id = s.department_id
             LEFT JOIN users u ON u.staff_id = s.staff_id
             WHERE s.staff_id = :staff_id
             LIMIT 1'
        );
        $stmt->execute(['staff_id' => $staffId]);
        $row = $stmt->fetch();
        return is_array($row) ? $row : null;
    }

    /**
     * Liste paginée (25 par page) avec recherche, filtre par département et par statut (EF-10).
     *
     * @param array{q?: string, department_id?: int|string, status?: string} $filters
     * @return array{rows: list<array<string, mixed>>, total: int, page: int, pages: int}
     */
    public static function listPaginated(array $filters = [], int $page = 1): array
    {
        $pdo = Database::connection();
        $page = max(1, $page);
        $conditions = [];
        $params = [];

        $deptId = (int) ($filters['department_id'] ?? 0);
        if ($deptId > 0) {
            $conditions[] = 's.department_id = :department_id';
            $params['department_id'] = $deptId;
        }

        $status = trim((string) ($filters['status'] ?? ''));
        if (in_array($status, ['actif', 'inactif'], true)) {
            $conditions[] = 's.status = :status';
            $params['status'] = $status;
        }

        $q = trim((string) ($filters['q'] ?? ''));
        if ($q !== '') {
            $conditions[] = '(s.name LIKE :q1 OR s.email LIKE :q2 OR s.position LIKE :q3)';
            $like = '%' . $q . '%';
            $params['q1'] = $like;
            $params['q2'] = $like;
            $params['q3'] = $like;
        }

        $where = $conditions !== [] ? 'WHERE ' . implode(' AND ', $conditions) : '';

        $countStmt = $pdo->prepare(
            "SELECT COUNT(*) FROM staff s {$where}"
        );
        $countStmt->execute($params);
        $total = (int) $countStmt->fetchColumn();
        $pages = max(1, (int) ceil($total / self::PER_PAGE));
        $page = min($page, $pages);
        $offset = ($page - 1) * self::PER_PAGE;

        $stmt = $pdo->prepare(
            "SELECT s.staff_id, s.name, s.phone, s.email, s.address, s.position,
                    s.department_id, s.status,
                    d.department_name,
                    u.user_id AS linked_user_id,
                    u.username AS linked_username
             FROM staff s
             INNER JOIN departments d ON d.department_id = s.department_id
             LEFT JOIN users u ON u.staff_id = s.staff_id
             {$where}
             ORDER BY s.name ASC
             LIMIT :limit OFFSET :offset"
        );

        foreach ($params as $key => $value) {
            if ($key === 'department_id') {
                $stmt->bindValue(':' . $key, (int) $value, PDO::PARAM_INT);
            } else {
                $stmt->bindValue(':' . $key, (string) $value, PDO::PARAM_STR);
            }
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

    /**
     * Vérifie si une adresse e-mail est déjà utilisée par un autre dossier (EF-09).
     */
    public static function emailExists(string $email, int $excludeStaffId = 0): bool
    {
        $pdo = Database::connection();
        $stmt = $pdo->prepare(
            'SELECT 1 FROM staff
             WHERE LOWER(email) = LOWER(:email)
               AND staff_id <> :exclude_id
             LIMIT 1'
        );
        $stmt->execute([
            'email' => trim($email),
            'exclude_id' => $excludeStaffId,
        ]);
        return $stmt->fetchColumn() !== false;
    }

    /**
     * Crée un dossier du personnel et, si demandé (ADMIN), lie un compte disponible.
     *
     * @param array{name: string, phone: string, email: string, address: string, position: string, department_id: int, status: string} $data
     */
    public static function create(array $data, int $actorUserId, ?int $linkUserId = null): int
    {
        $pdo = Database::connection();
        $pdo->beginTransaction();

        try {
            $stmt = $pdo->prepare(
                'INSERT INTO staff (name, phone, email, address, position, department_id, status)
                 VALUES (:name, :phone, :email, :address, :position, :department_id, :status)'
            );
            $stmt->execute([
                'name' => $data['name'],
                'phone' => $data['phone'] !== '' ? $data['phone'] : null,
                'email' => $data['email'],
                'address' => $data['address'] !== '' ? $data['address'] : null,
                'position' => $data['position'],
                'department_id' => $data['department_id'],
                'status' => $data['status'] === 'inactif' ? 'inactif' : 'actif',
            ]);

            $staffId = (int) $pdo->lastInsertId();

            if ($linkUserId !== null && $linkUserId > 0) {
                $linkStmt = $pdo->prepare(
                    'UPDATE users SET staff_id = :staff_id WHERE user_id = :user_id AND staff_id IS NULL'
                );
                $linkStmt->execute([
                    'staff_id' => $staffId,
                    'user_id' => $linkUserId,
                ]);
            }
            if ($data['status'] === 'inactif') {
                self::deactivateLinkedAccount($pdo, $staffId, $actorUserId);
            }

            $pdo->commit();
            return $staffId;
        } catch (\Throwable $exception) {
            $pdo->rollBack();
            throw $exception;
        }
    }

    /**
     * Met à jour un dossier du personnel et ajuste facultativement la liaison compte (ADMIN).
     *
     * @param array{name: string, phone: string, email: string, address: string, position: string, department_id: int, status: string} $data
     */
    public static function update(
        int $staffId,
        array $data,
        int $actorUserId,
        bool $updateUserLink = false,
        ?int $linkUserId = null
    ): void
    {
        $pdo = Database::connection();
        $pdo->beginTransaction();

        try {
            $stmt = $pdo->prepare(
                'UPDATE staff
                 SET name = :name,
                     phone = :phone,
                     email = :email,
                     address = :address,
                     position = :position,
                     department_id = :department_id,
                     status = :status
                 WHERE staff_id = :staff_id'
            );
            $stmt->execute([
                'name' => $data['name'],
                'phone' => $data['phone'] !== '' ? $data['phone'] : null,
                'email' => $data['email'],
                'address' => $data['address'] !== '' ? $data['address'] : null,
                'position' => $data['position'],
                'department_id' => $data['department_id'],
                'status' => $data['status'] === 'inactif' ? 'inactif' : 'actif',
                'staff_id' => $staffId,
            ]);

            // Avant le changement de liaison : délier le compte ne doit pas le laisser actif.
            if ($data['status'] === 'inactif') {
                self::deactivateLinkedAccount($pdo, $staffId, $actorUserId);
            }

            if ($updateUserLink) {
                $clearStmt = $pdo->prepare('UPDATE users SET staff_id = NULL WHERE staff_id = :staff_id');
                $clearStmt->execute(['staff_id' => $staffId]);

                if ($linkUserId !== null && $linkUserId > 0) {
                    $assignStmt = $pdo->prepare(
                        'UPDATE users SET staff_id = :staff_id WHERE user_id = :user_id AND staff_id IS NULL'
                    );
                    $assignStmt->execute([
                        'staff_id' => $staffId,
                        'user_id' => $linkUserId,
                    ]);
                    if ($data['status'] === 'inactif') {
                        self::deactivateLinkedAccount($pdo, $staffId, $actorUserId);
                    }
                }
            }

            $pdo->commit();
        } catch (\Throwable $exception) {
            $pdo->rollBack();
            throw $exception;
        }
    }

    /**
     * Effectif actif de chaque département, y compris ceux sans personnel (EF-30).
     *
     * @return list<array{department_name: string, total: int}>
     */
    public static function activeCountByDepartment(): array
    {
        $rows = Database::connection()->query(
            "SELECT d.department_name, COUNT(s.staff_id) AS total
             FROM departments d
             LEFT JOIN staff s ON s.department_id = d.department_id AND s.status = 'actif'
             GROUP BY d.department_id, d.department_name
             ORDER BY total DESC, d.department_name ASC"
        )->fetchAll();

        return array_map(
            static fn (array $row): array => [
                'department_name' => (string) $row['department_name'],
                'total' => (int) $row['total'],
            ],
            $rows
        );
    }

    /**
     * Archive ou réactive un dossier sans jamais le supprimer (EF-11).
     * L'archivage désactive le compte lié ; la réactivation du dossier ne rouvre pas l'accès.
     */
    public static function setStatus(int $staffId, string $status, int $actorUserId): void
    {
        $pdo = Database::connection();
        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare('UPDATE staff SET status = :status WHERE staff_id = :staff_id');
            $stmt->execute([
                'status' => $status === 'actif' ? 'actif' : 'inactif',
                'staff_id' => $staffId,
            ]);
            if ($status !== 'actif') {
                self::deactivateLinkedAccount($pdo, $staffId, $actorUserId);
            }
            $pdo->commit();
        } catch (\Throwable $exception) {
            $pdo->rollBack();
            throw $exception;
        }
    }

    /**
     * Désactive et journalise le compte lié, dans la transaction de l'archivage (EF-04, EF-11).
     */
    private static function deactivateLinkedAccount(PDO $pdo, int $staffId, int $actorUserId): void
    {
        $select = $pdo->prepare(
            "SELECT user_id, username FROM users WHERE staff_id = :staff_id AND status = 'actif' FOR UPDATE"
        );
        $select->execute(['staff_id' => $staffId]);
        $account = $select->fetch();
        if (!is_array($account)) {
            return;
        }

        $update = $pdo->prepare("UPDATE users SET status = 'inactif' WHERE user_id = :user_id");
        $update->execute(['user_id' => $account['user_id']]);
        AuditLog::write(
            $actorUserId,
            'user_deactivated',
            'users',
            (int) $account['user_id'],
            sprintf('Compte %s désactivé : dossier du personnel #%d archivé.', (string) $account['username'], $staffId)
        );
    }

    /**
     * Motif de refus d'un archivage, ou null s'il est permis.
     * L'archivage coupe un accès : il suit les mêmes protections que la désactivation d'un compte.
     */
    public static function archiveRefusal(string $actorRole, int $actorUserId, ?int $linkedUserId, ?string $linkedRole): ?string
    {
        if ($linkedUserId !== null && $linkedUserId === $actorUserId) {
            return 'Vous ne pouvez pas archiver votre propre dossier : votre compte serait désactivé.';
        }
        if (strtoupper((string) $linkedRole) === 'ADMIN' && strtoupper($actorRole) !== 'ADMIN') {
            return 'Seul un administrateur peut archiver le dossier d’un administrateur.';
        }

        return null;
    }

    /**
     * Comptes utilisateurs non liés à un autre dossier (pour la liste déroulante ADMIN).
     *
     * @return list<array{user_id: int, username: string, email: string, role: string}>
     */
    public static function availableUsers(int $includeStaffId = 0): array
    {
        $pdo = Database::connection();
        $stmt = $pdo->prepare(
            'SELECT user_id, username, email, role
             FROM users
             WHERE staff_id IS NULL OR staff_id = :include_staff_id
             ORDER BY username ASC'
        );
        $stmt->execute(['include_staff_id' => $includeStaffId]);
        /** @var list<array{user_id: int, username: string, email: string, role: string}> $rows */
        $rows = $stmt->fetchAll();
        return $rows;
    }

    /**
     * Validation pure d'un dossier du personnel (testable sans base de données).
     *
     * @param array{name: string, phone: string, email: string, address: string, position: string, department_id: int} $data
     * @return list<string>
     */
    public static function validateFields(array $data): array
    {
        $errors = [];

        $name = trim($data['name']);
        if ($name === '' || mb_strlen($name, 'UTF-8') < 2) {
            $errors[] = 'Le nom complet est obligatoire (2 caractères minimum).';
        } elseif (mb_strlen($name, 'UTF-8') > 150) {
            $errors[] = 'Le nom complet ne doit pas dépasser 150 caractères.';
        }

        $email = trim($data['email']);
        if ($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            $errors[] = 'Veuillez saisir une adresse e-mail valide.';
        } elseif (mb_strlen($email, 'UTF-8') > 190) {
            $errors[] = 'L’adresse e-mail ne doit pas dépasser 190 caractères.';
        }

        $position = trim($data['position']);
        if ($position === '' || mb_strlen($position, 'UTF-8') < 2) {
            $errors[] = 'La fonction est obligatoire.';
        } elseif (mb_strlen($position, 'UTF-8') > 120) {
            $errors[] = 'La fonction ne doit pas dépasser 120 caractères.';
        }

        if ($data['department_id'] <= 0) {
            $errors[] = 'Veuillez sélectionner un département valide.';
        }

        if (mb_strlen(trim($data['phone']), 'UTF-8') > 40) {
            $errors[] = 'Le téléphone ne doit pas dépasser 40 caractères.';
        }

        if (mb_strlen(trim($data['address']), 'UTF-8') > 255) {
            $errors[] = 'L’adresse ne doit pas dépasser 255 caractères.';
        }

        return $errors;
    }
}
