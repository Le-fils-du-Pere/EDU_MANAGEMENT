<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use App\Core\PasswordPolicy;
use PDO;
use RuntimeException;

/**
 * Modèle de gestion des comptes utilisateurs (table users).
 * Toutes les requêtes sont préparées nativement (ENF-02).
 */
final class User
{
    public const PER_PAGE = 25;
    public const ALLOWED_ROLES = ['ADMIN', 'ADMINISTRATIF', 'PEDAGOGIQUE'];

    /**
     * Recherche un compte par identifiant ou adresse e-mail.
     *
     * @return array<string, mixed>|null
     */
    public static function findByLogin(string $identifier): ?array
    {
        $pdo = Database::connection();
        $stmt = $pdo->prepare(
            'SELECT u.user_id, u.staff_id, u.username, u.email, u.password_hash,
                    u.role, u.is_coordinator, u.status, u.must_change_password, u.temp_password_expires_at,
                    u.last_login_at,
                    s.name AS staff_name, s.phone AS staff_phone, s.address AS staff_address
             FROM users u
             LEFT JOIN staff s ON s.staff_id = u.staff_id
             WHERE u.username = :login_user OR u.email = :login_email
             LIMIT 1'
        );
        $stmt->execute([
            'login_user' => trim($identifier),
            'login_email' => trim($identifier),
        ]);

        $row = $stmt->fetch();
        return is_array($row) ? $row : null;
    }

    /**
     * Recherche un compte par clé primaire.
     *
     * @return array<string, mixed>|null
     */
    public static function findById(int $userId): ?array
    {
        $pdo = Database::connection();
        $stmt = $pdo->prepare(
            'SELECT u.user_id, u.staff_id, u.username, u.email, u.password_hash,
                    u.role, u.is_coordinator, u.status, u.must_change_password, u.temp_password_expires_at,
                    u.last_login_at,
                    s.name AS staff_name, s.phone AS staff_phone, s.address AS staff_address,
                    s.position AS staff_position
             FROM users u
             LEFT JOIN staff s ON s.staff_id = u.staff_id
             WHERE u.user_id = :user_id
             LIMIT 1'
        );
        $stmt->execute(['user_id' => $userId]);

        $row = $stmt->fetch();
        return is_array($row) ? $row : null;
    }

    /**
     * Liste paginée (25 par page) des comptes utilisateurs avec recherche et filtres.
     *
     * @param array{q?: string, role?: string, status?: string} $filters
     * @return array{rows: list<array<string, mixed>>, total: int, page: int, pages: int}
     */
    public static function listPaginated(array $filters = [], int $page = 1): array
    {
        $pdo = Database::connection();
        $page = max(1, $page);
        $conditions = [];
        $params = [];

        $role = strtoupper(trim((string) ($filters['role'] ?? '')));
        if (in_array($role, self::ALLOWED_ROLES, true)) {
            $conditions[] = 'u.role = :role';
            $params['role'] = $role;
        } elseif ($role === 'COORDINATEUR') {
            $conditions[] = 'u.role = :role_coord AND u.is_coordinator = 1';
            $params['role_coord'] = 'PEDAGOGIQUE';
        }

        $status = trim((string) ($filters['status'] ?? ''));
        if (in_array($status, ['actif', 'inactif'], true)) {
            $conditions[] = 'u.status = :status';
            $params['status'] = $status;
        }

        $q = trim((string) ($filters['q'] ?? ''));
        if ($q !== '') {
            $conditions[] = '(u.username LIKE :q1 OR u.email LIKE :q2 OR s.name LIKE :q3)';
            $like = '%' . $q . '%';
            $params['q1'] = $like;
            $params['q2'] = $like;
            $params['q3'] = $like;
        }

        $where = $conditions !== [] ? 'WHERE ' . implode(' AND ', $conditions) : '';

        $countStmt = $pdo->prepare(
            "SELECT COUNT(*) FROM users u
             LEFT JOIN staff s ON s.staff_id = u.staff_id
             {$where}"
        );
        $countStmt->execute($params);
        $total = (int) $countStmt->fetchColumn();
        $pages = max(1, (int) ceil($total / self::PER_PAGE));
        $page = min($page, $pages);
        $offset = ($page - 1) * self::PER_PAGE;

        $stmt = $pdo->prepare(
            "SELECT u.user_id, u.staff_id, u.username, u.email, u.role, u.is_coordinator,
                    u.status, u.must_change_password, u.temp_password_expires_at,
                    COALESCE(t.failed_attempts, 0) AS failed_attempts, COALESCE(t.blocked_ips, 0) AS blocked_ips,
                    u.last_login_at, s.name AS staff_name
             FROM users u
             LEFT JOIN staff s ON s.staff_id = u.staff_id
             LEFT JOIN (
                 SELECT user_id, MAX(failures) AS failed_attempts, SUM(failures >= :max_failures) AS blocked_ips
                 FROM login_throttle
                 WHERE user_id IS NOT NULL AND expires_at > :now
                 GROUP BY user_id
             ) t ON t.user_id = u.user_id
             {$where}
             ORDER BY u.username ASC
             LIMIT :limit OFFSET :offset"
        );

        foreach ($params as $key => $value) {
            $stmt->bindValue(':' . $key, $value, PDO::PARAM_STR);
        }
        $stmt->bindValue(':max_failures', LoginThrottle::MAX_PER_ACCOUNT, PDO::PARAM_INT);
        $stmt->bindValue(':now', date('Y-m-d H:i:s'), PDO::PARAM_STR);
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
     * Crée un compte utilisateur avec mot de passe temporaire (changement forcé).
     *
     * @param array{staff_id: int|null, username: string, email: string, password: string, role: string, is_coordinator: bool, status: string} $data
     */
    public static function create(array $data): int
    {
        return self::guardArchived($data['staff_id'], $data['status'], static fn (): int => self::insert($data));
    }

    /**
     * @param array{staff_id: int|null, username: string, email: string, password: string, role: string, is_coordinator: bool, status: string} $data
     */
    private static function insert(array $data): int
    {
        $pdo = Database::connection();
        $stmt = $pdo->prepare(
            'INSERT INTO users (
                staff_id, username, email, password_hash, role,
                is_coordinator, status, must_change_password, temp_password_expires_at
             ) VALUES (
                :staff_id, :username, :email, :password_hash, :role,
                :is_coordinator, :status, 1, :temp_expires_at
             )'
        );
        $stmt->execute([
            'staff_id' => $data['staff_id'],
            'username' => $data['username'],
            'email' => $data['email'],
            'password_hash' => PasswordPolicy::hash($data['password']),
            'role' => $data['role'],
            'is_coordinator' => ($data['role'] === 'PEDAGOGIQUE' && $data['is_coordinator']) ? 1 : 0,
            'status' => $data['status'],
            'temp_expires_at' => PasswordPolicy::temporaryExpiry(),
        ]);

        return (int) $pdo->lastInsertId();
    }

    /**
     * Met à jour les informations et droits d'un compte existant.
     *
     * @param array{staff_id: int|null, username: string, email: string, role: string, is_coordinator: bool, status: string} $data
     */
    public static function update(int $userId, array $data): void
    {
        self::guardArchived($data['staff_id'], $data['status'], static fn () => self::applyUpdate($userId, $data));
    }

    /**
     * @param array{staff_id: int|null, username: string, email: string, role: string, is_coordinator: bool, status: string} $data
     */
    private static function applyUpdate(int $userId, array $data): void
    {
        $pdo = Database::connection();
        $stmt = $pdo->prepare(
            'UPDATE users
             SET staff_id = :staff_id,
                 username = :username,
                 email = :email,
                 role = :role,
                 is_coordinator = :is_coordinator,
                 status = :status
             WHERE user_id = :user_id'
        );
        $stmt->execute([
            'staff_id' => $data['staff_id'],
            'username' => $data['username'],
            'email' => $data['email'],
            'role' => $data['role'],
            'is_coordinator' => ($data['role'] === 'PEDAGOGIQUE' && $data['is_coordinator']) ? 1 : 0,
            'status' => $data['status'],
            'user_id' => $userId,
        ]);
    }

    public static function setStatus(int $userId, string $status): void
    {
        $account = self::findById($userId);
        $staffId = isset($account['staff_id']) ? (int) $account['staff_id'] : null;

        self::guardArchived($staffId, $status, static function () use ($userId, $status): void {
            $stmt = Database::connection()->prepare('UPDATE users SET status = :status WHERE user_id = :user_id');
            $stmt->execute([
                'status' => $status === 'actif' ? 'actif' : 'inactif',
                'user_id' => $userId,
            ]);
        });
    }

    /**
     * Refuse un compte actif lié à un dossier archivé (EF-11).
     * Le dossier est verrouillé : un archivage simultané ne peut pas s'intercaler.
     *
     * @throws RuntimeException message destiné à l'utilisateur
     */
    private static function guardArchived(?int $staffId, string $status, callable $write): mixed
    {
        if ($staffId === null || $status !== 'actif') {
            return $write();
        }

        $pdo = Database::connection();
        $pdo->beginTransaction();
        try {
            $lock = $pdo->prepare('SELECT status FROM staff WHERE staff_id = :staff_id FOR UPDATE');
            $lock->execute(['staff_id' => $staffId]);
            if ($lock->fetchColumn() === 'inactif') {
                throw new RuntimeException('Ce compte est lié à un dossier archivé. Réactivez d’abord le dossier du personnel.');
            }
            $result = $write();
            $pdo->commit();
            return $result;
        } catch (\Throwable $exception) {
            $pdo->rollBack();
            throw $exception;
        }
    }

    public static function recordSuccessfulLogin(int $userId): void
    {
        $pdo = Database::connection();
        $stmt = $pdo->prepare(
            'UPDATE users
             SET last_login_at = :last_login_at
             WHERE user_id = :user_id'
        );
        $stmt->execute([
            'last_login_at' => date('Y-m-d H:i:s'),
            'user_id' => $userId,
        ]);
    }

    /**
     * Remplace le mot de passe et lève/active l'obligation de changement.
     */
    public static function updatePassword(int $userId, string $plainPassword, bool $mustChange): void
    {
        $pdo = Database::connection();
        $stmt = $pdo->prepare(
            'UPDATE users
             SET password_hash = :password_hash,
                 must_change_password = :must_change,
                 temp_password_expires_at = :temp_expires_at
             WHERE user_id = :user_id'
        );
        $stmt->execute([
            'password_hash' => PasswordPolicy::hash($plainPassword),
            'must_change' => $mustChange ? 1 : 0,
            'temp_expires_at' => $mustChange ? PasswordPolicy::temporaryExpiry() : null,
            'user_id' => $userId,
        ]);
        LoginThrottle::clearUser($userId);
    }

    /**
     * Met à jour uniquement téléphone et adresse du dossier personnel lié (EF-07).
     */
    public static function updateProfileStaff(int $staffId, string $phone, string $address): void
    {
        $pdo = Database::connection();
        $stmt = $pdo->prepare(
            'UPDATE staff
             SET phone = :phone,
                 address = :address
             WHERE staff_id = :staff_id'
        );
        $stmt->execute([
            'phone' => $phone !== '' ? $phone : null,
            'address' => $address !== '' ? $address : null,
            'staff_id' => $staffId,
        ]);
    }

    /**
     * Retourne vrai si un identifiant ou e-mail est déjà pris par un autre compte.
     */
    public static function existsConflict(string $username, string $email, int $excludeUserId = 0): ?string
    {
        $pdo = Database::connection();
        $stmt = $pdo->prepare(
            'SELECT username, email FROM users
             WHERE (username = :username OR email = :email)
               AND user_id <> :exclude_id
             LIMIT 1'
        );
        $stmt->execute([
            'username' => $username,
            'email' => $email,
            'exclude_id' => $excludeUserId,
        ]);
        $row = $stmt->fetch();
        if (!is_array($row)) {
            return null;
        }

        if (strcasecmp((string) $row['username'], $username) === 0) {
            return 'Ce nom d’utilisateur est déjà utilisé.';
        }

        return 'Cette adresse e-mail est déjà utilisée.';
    }

    /**
     * Liste les dossiers du personnel non liés à un autre compte.
     *
     * @return list<array{staff_id: int, name: string, email: string}>
     */
    public static function availableStaff(int $includeStaffId = 0): array
    {
        $pdo = Database::connection();
        $stmt = $pdo->prepare(
            'SELECT s.staff_id, s.name, s.email
             FROM staff s
             LEFT JOIN users u ON u.staff_id = s.staff_id
             WHERE u.user_id IS NULL OR s.staff_id = :include_id
             ORDER BY s.name ASC'
        );
        $stmt->execute(['include_id' => $includeStaffId]);
        /** @var list<array{staff_id: int, name: string, email: string}> $rows */
        $rows = $stmt->fetchAll();
        return $rows;
    }

    /**
     * Remplace une empreinte ancienne par une empreinte au coût actuel ; le mot de passe ne change pas.
     */
    public static function rehash(int $userId, string $plainPassword): string
    {
        $hash = PasswordPolicy::hash($plainPassword);
        $stmt = Database::connection()->prepare('UPDATE users SET password_hash = :password_hash WHERE user_id = :user_id');
        $stmt->execute(['password_hash' => $hash, 'user_id' => $userId]);

        return $hash;
    }
}
