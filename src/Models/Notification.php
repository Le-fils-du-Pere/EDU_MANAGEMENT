<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use PDO;
use Throwable;

/**
 * Notifications internes (EF-29).
 * Chaque lecture ou modification est limitée au destinataire (ENF-05).
 */
final class Notification
{
    public const PER_PAGE = 25;
    private const MAX_MESSAGE_LENGTH = 255;

    /**
     * Enregistre une notification. À appeler dans la transaction de l'action concernée :
     * l'action et sa notification sont alors validées ou annulées ensemble.
     */
    public static function send(int $userId, string $message, ?string $link): void
    {
        $stmt = Database::connection()->prepare(
            'INSERT INTO notifications (user_id, message, link, date, read_status)
             VALUES (:user_id, :message, :link, :created_at, 0)'
        );
        $stmt->execute([
            'user_id' => $userId,
            'message' => mb_substr($message, 0, self::MAX_MESSAGE_LENGTH, 'UTF-8'),
            'link' => $link,
            'created_at' => date('Y-m-d H:i:s'),
        ]);
    }

    /**
     * Compteur affiché sur chaque page. Une panne ici ne doit pas bloquer la page entière.
     */
    public static function unreadCount(int $userId): int
    {
        try {
            $stmt = Database::connection()->prepare(
                'SELECT COUNT(*) FROM notifications WHERE user_id = :user_id AND read_status = 0'
            );
            $stmt->execute(['user_id' => $userId]);
            return (int) $stmt->fetchColumn();
        } catch (Throwable $exception) {
            error_log('[Notification] ' . $exception->getMessage());
            return 0;
        }
    }

    /**
     * @return array{rows: list<array<string, mixed>>, total: int, page: int, pages: int}
     */
    public static function listPaginated(int $userId, bool $unreadOnly, int $page = 1): array
    {
        $pdo = Database::connection();
        $where = 'WHERE user_id = :user_id' . ($unreadOnly ? ' AND read_status = 0' : '');

        $countStmt = $pdo->prepare("SELECT COUNT(*) FROM notifications {$where}");
        $countStmt->execute(['user_id' => $userId]);
        $total = (int) $countStmt->fetchColumn();
        $pages = max(1, (int) ceil($total / self::PER_PAGE));
        $page = max(1, min($page, $pages));

        $stmt = $pdo->prepare(
            "SELECT notification_id, message, link, date, read_status
             FROM notifications
             {$where}
             ORDER BY date DESC, notification_id DESC
             LIMIT :limit OFFSET :offset"
        );
        $stmt->bindValue(':user_id', $userId, PDO::PARAM_INT);
        $stmt->bindValue(':limit', self::PER_PAGE, PDO::PARAM_INT);
        $stmt->bindValue(':offset', ($page - 1) * self::PER_PAGE, PDO::PARAM_INT);
        $stmt->execute();

        /** @var list<array<string, mixed>> $rows */
        $rows = $stmt->fetchAll();

        return ['rows' => $rows, 'total' => $total, 'page' => $page, 'pages' => $pages];
    }

    /**
     * Retourne la notification seulement si elle appartient à l'utilisateur.
     *
     * @return array<string, mixed>|null
     */
    public static function findForUser(int $notificationId, int $userId): ?array
    {
        $stmt = Database::connection()->prepare(
            'SELECT notification_id, link, read_status
             FROM notifications
             WHERE notification_id = :id AND user_id = :user_id'
        );
        $stmt->execute(['id' => $notificationId, 'user_id' => $userId]);
        $row = $stmt->fetch();

        return is_array($row) ? $row : null;
    }

    public static function markRead(int $notificationId, int $userId): void
    {
        $stmt = Database::connection()->prepare(
            'UPDATE notifications SET read_status = 1 WHERE notification_id = :id AND user_id = :user_id'
        );
        $stmt->execute(['id' => $notificationId, 'user_id' => $userId]);
    }

    public static function markAllRead(int $userId): int
    {
        $stmt = Database::connection()->prepare(
            'UPDATE notifications SET read_status = 1 WHERE user_id = :user_id AND read_status = 0'
        );
        $stmt->execute(['user_id' => $userId]);

        return $stmt->rowCount();
    }
}
