<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Csrf;
use App\Core\View;
use App\Models\AuditLog;

/**
 * Consultation en lecture seule du journal d'audit (EF-34), réservée à l'ADMIN.
 */
final class AuditController
{
    public function index(): void
    {
        $admin = Auth::requireRole(['ADMIN']);

        $filters = [
            'q' => trim((string) ($_GET['q'] ?? '')),
            'action' => trim((string) ($_GET['action'] ?? '')),
            'entity' => trim((string) ($_GET['entity'] ?? '')),
        ];
        $page = max(1, (int) ($_GET['page'] ?? 1));
        $result = AuditLog::listPaginated($filters, $page);

        echo View::render(
            'audit/index',
            [
                'title' => 'Journal d’audit',
                'user' => Auth::viewUser($admin),
                'rows' => $result['rows'],
                'total' => $result['total'],
                'page' => $result['page'],
                'pages' => $result['pages'],
                'filters' => $filters,
                'actions' => AuditLog::distinctActions(),
                'csrfToken' => Csrf::token(),
                'flashes' => flash_get(),
                'currentPath' => '/audit',
            ],
            'layout'
        );
    }
}
