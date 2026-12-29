<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use PDO;

/**
 * Journal d'audit en lecture seule côté interface (EF-34).
 * Enregistre chaque action sensible avec auteur, entité, IP et horodatage.
 */
final class AuditLog
{
    public const PER_PAGE = 25;

    /**
     * Inscrit une entrée sans interrompre le flux métier si le journal est indisponible.
     */
    public static function record(
        ?int $userId,
        string $action,
        string $entity,
        ?int $entityId = null,
        ?string $details = null
    ): void {
        try {
            self::write($userId, $action, $entity, $entityId, $details);
        } catch (\Throwable $exception) {
            error_log('[AuditLog] ' . $exception->getMessage());
        }
    }

    /**
     * Inscrit une entrée et laisse remonter l'erreur : à utiliser dans une transaction
     * lorsque l'action et sa trace doivent réussir ou échouer ensemble (EF-13).
     */
    public static function write(
        ?int $userId,
        string $action,
        string $entity,
        ?int $entityId = null,
        ?string $details = null
    ): void {
        $pdo = Database::connection();
        $stmt = $pdo->prepare(
            'INSERT INTO audit_log (user_id, action, entity, entity_id, details, ip, created_at)
             VALUES (:user_id, :action, :entity, :entity_id, :details, :ip, :created_at)'
        );
        $stmt->execute([
            'user_id' => $userId,
            'action' => mb_substr(trim($action), 0, 100, 'UTF-8'),
            'entity' => mb_substr(trim($entity), 0, 80, 'UTF-8'),
            'entity_id' => $entityId,
            'details' => $details !== null ? mb_substr(trim($details), 0, 1000, 'UTF-8') : null,
            'ip' => self::clientIp(),
            'created_at' => date('Y-m-d H:i:s'),
        ]);
    }

    /**
     * Liste paginée (25 par page) avec filtres facultatifs.
     *
     * @param array{q?: string, action?: string, entity?: string} $filters
     * @return array{rows: list<array<string, mixed>>, total: int, page: int, pages: int}
     */
    public static function listPaginated(array $filters = [], int $page = 1): array
    {
        $pdo = Database::connection();
        $page = max(1, $page);
        $conditions = [];
        $params = [];

        $action = trim((string) ($filters['action'] ?? ''));
        if ($action !== '') {
            $conditions[] = 'a.action = :action';
            $params['action'] = $action;
        }

        $entity = trim((string) ($filters['entity'] ?? ''));
        if ($entity !== '') {
            $conditions[] = 'a.entity = :entity';
            $params['entity'] = $entity;
        }

        $q = trim((string) ($filters['q'] ?? ''));
        if ($q !== '') {
            $conditions[] = '(a.details LIKE :q1 OR u.username LIKE :q2 OR a.action LIKE :q3)';
            $like = '%' . $q . '%';
            $params['q1'] = $like;
            $params['q2'] = $like;
            $params['q3'] = $like;
        }

        $where = $conditions !== [] ? 'WHERE ' . implode(' AND ', $conditions) : '';

        $countStmt = $pdo->prepare(
            "SELECT COUNT(*) FROM audit_log a
             LEFT JOIN users u ON u.user_id = a.user_id
             {$where}"
        );
        $countStmt->execute($params);
        $total = (int) $countStmt->fetchColumn();
        $pages = max(1, (int) ceil($total / self::PER_PAGE));
        $page = min($page, $pages);
        $offset = ($page - 1) * self::PER_PAGE;

        $stmt = $pdo->prepare(
            "SELECT a.log_id, a.user_id, a.action, a.entity, a.entity_id, a.details, a.ip, a.created_at,
                    u.username AS author_username
             FROM audit_log a
             LEFT JOIN users u ON u.user_id = a.user_id
             {$where}
             ORDER BY a.created_at DESC, a.log_id DESC
             LIMIT :limit OFFSET :offset"
        );

        foreach ($params as $key => $value) {
            $stmt->bindValue(':' . $key, $value, PDO::PARAM_STR);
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
     * Retourne la liste des actions distinctes pour alimenter les filtres.
     *
     * @return list<string>
     */
    public static function distinctActions(): array
    {
        $pdo = Database::connection();
        $stmt = $pdo->query('SELECT DISTINCT action FROM audit_log ORDER BY action ASC');
        /** @var list<string> $actions */
        $actions = $stmt->fetchAll(PDO::FETCH_COLUMN);
        return $actions;
    }

    public static function clientIp(): ?string
    {
        // X-Forwarded-For est modifiable par le client : seul l'en-tête du proxy de confiance est lu.
        if (config('app.trust_proxy') === true) {
            $realIp = trim((string) ($_SERVER['HTTP_X_REAL_IP'] ?? ''));
            if (filter_var($realIp, FILTER_VALIDATE_IP) !== false) {
                return $realIp;
            }
        }

        $remote = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
        return filter_var($remote, FILTER_VALIDATE_IP) !== false ? $remote : null;
    }
}
