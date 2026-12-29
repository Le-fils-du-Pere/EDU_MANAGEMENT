<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use DateTimeImmutable;

/**
 * Rapports filtrables (EF-31).
 *
 * Chaque rapport renvoie des cellules déjà mises en forme. L'écran, la version imprimable
 * et le CSV affichent ces mêmes cellules : leur contenu est donc identique (EF-32).
 */
final class Report
{
    public const TYPES = [
        'presences' => 'Présences',
        'conges' => 'Congés',
        'taches' => 'Tâches',
        'charge' => 'Charge d’enseignement',
    ];

    /** Aide affichée sous le titre : ce que la période filtre et comment lire les colonnes. */
    public const NOTES = [
        'presences' => 'Taux de présence : présents et retards, divisés par les jours saisis.',
        'conges' => 'Demandes dont les dates touchent la période. Les jours comptent toute la demande, week-ends compris.',
        'taches' => 'Tâches dont l’échéance est dans la période.',
        'charge' => 'Heures sur la période : emploi du temps hebdomadaire actuel répété sur la période, sans déduire congés ni jours fériés.',
    ];

    public const MAX_DAYS = 366;
    private const NONE = '—';

    /**
     * Rapports permis (matrice SRS section 3) : tous pour l'admin, administratifs ou pédagogiques sinon.
     *
     * @return list<string>
     */
    public static function allowedTypes(string $role, bool $isCoordinator): array
    {
        return match (true) {
            strtoupper($role) === 'ADMIN' => ['presences', 'conges', 'taches', 'charge'],
            strtoupper($role) === 'ADMINISTRATIF' => ['presences', 'conges', 'taches'],
            strtoupper($role) === 'PEDAGOGIQUE' && $isCoordinator => ['charge', 'taches'],
            default => [],
        };
    }

    /**
     * @return list<string>
     */
    public static function validatePeriod(string $from, string $to): array
    {
        if (!is_iso_date($from) || !is_iso_date($to)) {
            return ['Veuillez saisir une date de début et une date de fin valides.'];
        }
        if ($to < $from) {
            return ['La date de fin doit être postérieure ou égale à la date de début.'];
        }
        if (self::dayCount($from, $to) > self::MAX_DAYS) {
            return [sprintf('La période ne doit pas dépasser %d jours.', self::MAX_DAYS)];
        }

        return [];
    }

    /**
     * Nombre de jours, bornes comprises.
     */
    public static function dayCount(string $from, string $to): int
    {
        return (int) (new DateTimeImmutable($from))->diff(new DateTimeImmutable($to))->days + 1;
    }

    /**
     * Nombre de lundis, mardis, etc. dans une période, bornes comprises.
     *
     * @return array<string, int>
     */
    public static function weekdayCounts(string $from, string $to): array
    {
        $days = array_keys(Timetable::DAYS);
        $total = self::dayCount($from, $to);
        $first = (int) array_search(Timetable::dayKey($from), $days, true);

        $counts = array_fill_keys($days, intdiv($total, 7));
        for ($i = 0; $i < $total % 7; $i++) {
            $counts[$days[($first + $i) % 7]]++;
        }

        return $counts;
    }

    /**
     * @param array{int, int|null, string, bool, int|null} $taskScope portée de l'utilisateur sur les tâches
     * @return array{columns: list<array{label: string, numeric: bool}>, rows: list<list<string>>, totals: list<string>|null}
     */
    public static function build(string $type, string $from, string $to, int $departmentId, array $taskScope): array
    {
        return match ($type) {
            'presences' => self::attendance($from, $to, $departmentId),
            'conges' => self::leaves($from, $to, $departmentId),
            'taches' => self::tasks($from, $to, $departmentId, $taskScope),
            'charge' => self::workload($from, $to, $departmentId),
        };
    }

    /**
     * Personnel actif, plus les personnes archivées qui ont des présences dans la période.
     *
     * @return array{columns: list<array{label: string, numeric: bool}>, rows: list<list<string>>, totals: list<string>|null}
     */
    private static function attendance(string $from, string $to, int $departmentId): array
    {
        $params = ['date_from' => $from, 'date_to' => $to];
        $stmt = Database::connection()->prepare(
            "SELECT s.name, s.status, d.department_name,
                    COALESCE(SUM(a.status = 'present'), 0) AS present,
                    COALESCE(SUM(a.status = 'retard'), 0) AS retard,
                    COALESCE(SUM(a.status = 'absent'), 0) AS absent,
                    COALESCE(SUM(a.status = 'excuse'), 0) AS excuse
             FROM staff s
             INNER JOIN departments d ON d.department_id = s.department_id
             LEFT JOIN attendance a ON a.staff_id = s.staff_id AND a.date BETWEEN :date_from AND :date_to
             WHERE 1 = 1" . self::departmentFilter('s.department_id', $departmentId, $params) . "
             GROUP BY s.staff_id, s.name, s.status, d.department_name
             HAVING s.status = 'actif' OR COUNT(a.attendance_id) > 0
             ORDER BY d.department_name, s.name, s.staff_id"
        );
        $stmt->execute($params);

        $keys = ['present', 'retard', 'absent', 'excuse'];
        $sum = array_fill_keys($keys, 0);
        $rows = [];
        foreach ($stmt->fetchAll() as $row) {
            $counts = [];
            foreach ($keys as $key) {
                $counts[$key] = (int) $row[$key];
                $sum[$key] += $counts[$key];
            }
            $rows[] = [self::personName($row['name'], $row['status']), (string) $row['department_name'], ...self::attendanceCells($counts)];
        }

        return [
            'columns' => self::columns(['Nom', 'Département'], ['Présent', 'Retard', 'Absent', 'Excusé', 'Jours saisis', 'Taux de présence']),
            'rows' => $rows,
            'totals' => $rows === [] ? null : ['Total', '', ...self::attendanceCells($sum)],
        ];
    }

    /**
     * @param array{present: int, retard: int, absent: int, excuse: int} $counts
     * @return list<string>
     */
    private static function attendanceCells(array $counts): array
    {
        $recorded = array_sum($counts);
        $rate = $recorded === 0
            ? self::NONE
            : number_format(($counts['present'] + $counts['retard']) * 100 / $recorded, 1, ',', '') . ' %';

        return [...array_map('strval', array_values($counts)), (string) $recorded, $rate];
    }

    /**
     * @return array{columns: list<array{label: string, numeric: bool}>, rows: list<list<string>>, totals: null}
     */
    private static function leaves(string $from, string $to, int $departmentId): array
    {
        $params = ['date_from' => $from, 'date_to' => $to];
        $stmt = Database::connection()->prepare(
            'SELECT s.name, s.status AS staff_status, d.department_name, l.start_date, l.end_date, l.status,
                    u.username AS decided_by, l.decided_at
             FROM leave_requests l
             INNER JOIN staff s ON s.staff_id = l.staff_id
             INNER JOIN departments d ON d.department_id = s.department_id
             LEFT JOIN users u ON u.user_id = l.decided_by
             WHERE l.end_date >= :date_from AND l.start_date <= :date_to'
             . self::departmentFilter('s.department_id', $departmentId, $params) . '
             ORDER BY l.start_date, s.name, l.leave_id'
        );
        $stmt->execute($params);

        $rows = [];
        foreach ($stmt->fetchAll() as $row) {
            $rows[] = [
                self::personName($row['name'], $row['staff_status']),
                (string) $row['department_name'],
                self::date($row['start_date']),
                self::date($row['end_date']),
                LeaveRequest::statusLabel((string) $row['status']),
                (string) ($row['decided_by'] ?? self::NONE),
                self::date($row['decided_at']),
                (string) self::dayCount((string) $row['start_date'], (string) $row['end_date']),
            ];
        }

        return [
            'columns' => self::columns(['Nom', 'Département', 'Début', 'Fin', 'Statut', 'Décidé par', 'Décidé le'], ['Jours']),
            'rows' => $rows,
            'totals' => null,
        ];
    }

    /**
     * @param array{int, int|null, string, bool, int|null} $scope
     * @return array{columns: list<array{label: string, numeric: bool}>, rows: list<list<string>>, totals: null}
     */
    private static function tasks(string $from, string $to, int $departmentId, array $scope): array
    {
        $rows = [];
        foreach (Task::listDueBetween($from, $to, $departmentId, ...$scope) as $row) {
            $rows[] = [
                (string) $row['title'],
                (string) $row['assignee_name'],
                (string) ($row['department_name'] ?? self::NONE),
                Task::priorityLabel((string) $row['priority']),
                self::date($row['due_date']),
                Task::statusLabel((string) $row['status']),
                Task::isOverdue((string) $row['due_date'], (string) $row['status']) ? 'Oui' : 'Non',
                (int) $row['progress'] . ' %',
            ];
        }

        return [
            'columns' => self::columns(['Tâche', 'Responsable', 'Département', 'Priorité', 'Échéance', 'Statut', 'En retard'], ['Avancement']),
            'rows' => $rows,
            'totals' => null,
        ];
    }

    /**
     * Une ligne par enseignant ayant une affectation ou un créneau.
     *
     * @return array{columns: list<array{label: string, numeric: bool}>, rows: list<list<string>>, totals: list<string>|null}
     */
    private static function workload(string $from, string $to, int $departmentId): array
    {
        $params = [];
        $filter = self::departmentFilter('s.department_id', $departmentId, $params);
        if ($departmentId > 0) {
            $params['department_id_2'] = $departmentId;
        }
        $stmt = Database::connection()->prepare(
            "SELECT s.staff_id, s.name, s.status, d.department_name, tt.subject_id, tt.class_label, tt.day, tt.start_time, tt.end_time
             FROM timetables tt
             INNER JOIN staff s ON s.staff_id = tt.staff_id
             INNER JOIN departments d ON d.department_id = s.department_id
             WHERE 1 = 1{$filter}
             UNION ALL
             SELECT s.staff_id, s.name, s.status, d.department_name, ta.subject_id, ta.class_label, NULL, NULL, NULL
             FROM teaching_assignments ta
             INNER JOIN staff s ON s.staff_id = ta.staff_id
             INNER JOIN departments d ON d.department_id = s.department_id
             WHERE 1 = 1" . str_replace(':department_id', ':department_id_2', $filter) . '
             ORDER BY department_name, name, staff_id'
        );
        $stmt->execute($params);

        $weekdays = self::weekdayCounts($from, $to);
        $teachers = [];
        foreach ($stmt->fetchAll() as $row) {
            $teacher = &$teachers[(int) $row['staff_id']];
            $teacher ??= [
                'name' => self::personName($row['name'], $row['status']),
                'department' => (string) $row['department_name'],
                'subjects' => [], 'classes' => [], 'slots' => 0, 'week' => 0, 'period' => 0,
            ];
            $teacher['subjects'][(int) $row['subject_id']] = true;
            $teacher['classes'][mb_strtolower((string) $row['class_label'], 'UTF-8')] = true;
            if ($row['day'] !== null) {
                $minutes = (int) Timetable::timeToMinutes((string) $row['end_time']) - (int) Timetable::timeToMinutes((string) $row['start_time']);
                $teacher['slots']++;
                $teacher['week'] += $minutes;
                $teacher['period'] += $minutes * $weekdays[(string) $row['day']];
            }
            unset($teacher);
        }

        $rows = [];
        foreach ($teachers as $teacher) {
            $rows[] = [
                $teacher['name'],
                $teacher['department'],
                (string) count($teacher['subjects']),
                (string) count($teacher['classes']),
                (string) $teacher['slots'],
                self::hours($teacher['week']),
                self::hours($teacher['period']),
            ];
        }

        return [
            'columns' => self::columns(['Enseignant', 'Département'], ['Matières', 'Classes', 'Créneaux par semaine', 'Heures par semaine', 'Heures sur la période']),
            'rows' => $rows,
            // Une matière ou une classe peut être partagée : ces deux colonnes ne s'additionnent pas.
            'totals' => $rows === [] ? null : [
                'Total', '', '', '',
                (string) array_sum(array_column($teachers, 'slots')),
                self::hours(array_sum(array_column($teachers, 'week'))),
                self::hours(array_sum(array_column($teachers, 'period'))),
            ],
        ];
    }

    /**
     * CSV en UTF-8 avec BOM et point-virgule, lu directement par Excel en français.
     *
     * @param array{columns: list<array{label: string, numeric: bool}>, rows: list<list<string>>, totals: list<string>|null} $report
     */
    public static function toCsv(array $report): string
    {
        $lines = [array_column($report['columns'], 'label'), ...$report['rows']];
        if ($report['totals'] !== null) {
            $lines[] = $report['totals'];
        }

        $stream = fopen('php://temp', 'w+b');
        fwrite($stream, "\xEF\xBB\xBF");
        foreach ($lines as $line) {
            fputcsv($stream, array_map('csv_safe', $line), ';', '"', '', "\r\n");
        }
        rewind($stream);
        $csv = (string) stream_get_contents($stream);
        fclose($stream);

        return $csv;
    }

    /**
     * @param list<string> $text
     * @param list<string> $numeric
     * @return list<array{label: string, numeric: bool}>
     */
    private static function columns(array $text, array $numeric): array
    {
        return [
            ...array_map(static fn (string $label): array => ['label' => $label, 'numeric' => false], $text),
            ...array_map(static fn (string $label): array => ['label' => $label, 'numeric' => true], $numeric),
        ];
    }

    /**
     * @param array<string, int|string> $params
     */
    private static function departmentFilter(string $column, int $departmentId, array &$params): string
    {
        if ($departmentId <= 0) {
            return '';
        }
        $params['department_id'] = $departmentId;

        return " AND {$column} = :department_id";
    }

    private static function personName(mixed $name, mixed $status): string
    {
        return (string) $name . ((string) $status === 'inactif' ? ' (archivé)' : '');
    }

    private static function date(mixed $value): string
    {
        return $value === null ? self::NONE : date('d/m/Y', (int) strtotime((string) $value));
    }

    private static function hours(int $minutes): string
    {
        return number_format($minutes / 60, 2, ',', '');
    }
}
