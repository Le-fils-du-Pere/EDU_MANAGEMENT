<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Csrf;
use App\Core\View;
use App\Models\Notification;

/**
 * Notifications de l'utilisateur connecté (EF-29) : chacun ne voit que les siennes.
 */
final class NotificationController
{
    public function index(): void
    {
        $user = Auth::requireAccess('notifications');
        $unreadOnly = !empty($_GET['unread']);
        $result = Notification::listPaginated((int) $user['user_id'], $unreadOnly, max(1, (int) ($_GET['page'] ?? 1)));

        echo View::render(
            'notifications/index',
            [
                'title' => 'Notifications',
                'user' => Auth::viewUser($user),
                'rows' => $result['rows'],
                'total' => $result['total'],
                'page' => $result['page'],
                'pages' => $result['pages'],
                'unreadOnly' => $unreadOnly,
                'csrfToken' => Csrf::token(),
                'flashes' => flash_get(),
                'currentPath' => '/notifications',
            ],
            'layout'
        );
    }

    /**
     * Marque la notification comme lue, puis ouvre l'élément concerné.
     */
    public function open(): void
    {
        Csrf::requireValid();
        $user = Auth::requireAccess('notifications');
        $userId = (int) $user['user_id'];
        $notification = Notification::findForUser((int) ($_POST['notification_id'] ?? 0), $userId);

        if ($notification === null) {
            flash_set('error', 'Notification introuvable.');
            redirect('/notifications');
        }

        Notification::markRead((int) $notification['notification_id'], $userId);
        $link = (string) ($notification['link'] ?? '');
        redirect($link !== '' ? $link : '/notifications');
    }

    public function markAllRead(): void
    {
        Csrf::requireValid();
        $user = Auth::requireAccess('notifications');
        $count = Notification::markAllRead((int) $user['user_id']);

        flash_set(
            $count > 0 ? 'success' : 'info',
            $count > 0 ? sprintf('%d notification(s) marquée(s) comme lue(s).', $count) : 'Aucune notification non lue.'
        );
        redirect('/notifications');
    }
}
