<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Csrf;
use App\Core\View;
use App\Models\AuditLog;
use App\Models\Department;
use App\Models\Report;
use App\Models\Staff;

/**
 * Rapports : écran filtrable, version imprimable et export CSV (EF-31, EF-32).
 */
final class ReportController
{
    public function index(): void
    {
        $user = Auth::requireAccess('reports');
        $request = $this->readRequest($user);

        echo View::render(
            'reports/index',
            $request + [
                'title' => 'Rapports',
                'user' => Auth::viewUser($user),
                'types' => array_intersect_key(Report::TYPES, array_flip($request['allowed'])),
                'departments' => Department::options(),
                'report' => $request['errors'] === [] ? $this->build($user, $request) : null,
                'csrfToken' => Csrf::token(),
                'flashes' => flash_get(),
                'currentPath' => '/reports',
            ],
            'layout'
        );
    }

    public function printView(): void
    {
        $user = Auth::requireAccess('reports');
        $request = $this->requireValidRequest($user);

        echo View::render('reports/print', $request + [
            'title' => 'Rapport : ' . Report::TYPES[$request['type']],
            'report' => $this->build($user, $request),
        ]);
    }

    public function export(): void
    {
        $user = Auth::requireAccess('reports');
        $request = $this->requireValidRequest($user);
        $csv = Report::toCsv($this->build($user, $request));

        // L'export sort des données personnelles de l'application : sans trace au journal, pas d'export (EF-34).
        AuditLog::write(
            (int) $user['user_id'],
            'report_exported',
            'reports',
            null,
            sprintf(
                'Export CSV « %s » du %s au %s (%s).',
                Report::TYPES[$request['type']],
                $request['from'],
                $request['to'],
                $request['departmentName']
            )
        );

        header('Content-Type: text/csv; charset=UTF-8');
        header(sprintf(
            'Content-Disposition: attachment; filename="rapport-%s_%s_%s.csv"',
            $request['type'],
            $request['from'],
            $request['to']
        ));
        header('Cache-Control: no-store');
        echo $csv;
    }

    /**
     * @param array<string, mixed> $user
     * @return array{type: string, allowed: list<string>, from: string, to: string, departmentId: int, departmentName: string, query: string, errors: list<string>}
     */
    private function readRequest(array $user): array
    {
        $allowed = Report::allowedTypes((string) $user['role'], !empty($user['is_coordinator']));
        $type = $this->param('type');
        if (!isset(Report::TYPES[$type])) {
            $type = $allowed[0];
        } elseif (!in_array($type, $allowed, true)) {
            Auth::forbidden('Votre rôle ne donne pas accès à ce rapport.');
        }

        $from = $this->param('from', date('Y-m-01'));
        $to = $this->param('to', date('Y-m-t'));
        $errors = Report::validatePeriod($from, $to);

        $departmentId = (int) $this->param('department_id');
        $department = $departmentId > 0 ? Department::findById($departmentId) : null;
        if ($departmentId !== 0 && $department === null) {
            $errors[] = 'Le département sélectionné est introuvable.';
        }

        return [
            'type' => $type,
            'allowed' => $allowed,
            'from' => $from,
            'to' => $to,
            'departmentId' => $departmentId,
            'departmentName' => (string) ($department['department_name'] ?? 'Tous les départements'),
            'query' => http_build_query(['type' => $type, 'from' => $from, 'to' => $to, 'department_id' => $departmentId]),
            'errors' => $errors,
        ];
    }

    /**
     * Un filtre invalide ne doit jamais produire un document qui semble complet.
     *
     * @param array<string, mixed> $user
     * @return array<string, mixed>
     */
    private function requireValidRequest(array $user): array
    {
        $request = $this->readRequest($user);
        if ($request['errors'] !== []) {
            redirect('/reports?' . $request['query']);
        }

        return $request;
    }

    private function param(string $name, string $default = ''): string
    {
        $value = $_GET[$name] ?? $default;

        return is_string($value) ? trim($value) : $default;
    }

    /**
     * @param array<string, mixed> $user
     * @param array<string, mixed> $request
     * @return array{columns: list<array{label: string, numeric: bool}>, rows: list<list<string>>, totals: list<string>|null}
     */
    private function build(array $user, array $request): array
    {
        $staffId = isset($user['staff_id']) ? (int) $user['staff_id'] : null;
        $record = $staffId !== null ? Staff::findById($staffId) : null;

        return Report::build($request['type'], $request['from'], $request['to'], $request['departmentId'], [
            (int) $user['user_id'],
            $staffId,
            (string) $user['role'],
            !empty($user['is_coordinator']),
            $record !== null ? (int) $record['department_id'] : null,
        ]);
    }
}
