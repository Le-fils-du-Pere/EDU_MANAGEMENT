<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use PDO;

/**
 * Modèle de gestion des emplois du temps (EF-25 et EF-26).
 * Règle de conflit (Conception section 5) :
 * même jour, même enseignant OU salle OU classe, ET start_time < new_end AND end_time > new_start.
 * Les créneaux consécutifs (ex. 08:00-10:00 puis 10:00-12:00) sont acceptés.
 */
final class Timetable
{
    public const DAYS = [
        'lundi' => 'Lundi',
        'mardi' => 'Mardi',
        'mercredi' => 'Mercredi',
        'jeudi' => 'Jeudi',
        'vendredi' => 'Vendredi',
        'samedi' => 'Samedi',
        'dimanche' => 'Dimanche',
    ];

    /**
     * Jour de la semaine d'une date ISO, tel qu'enregistré dans la colonne day.
     */
    public static function dayKey(string $isoDate): string
    {
        return array_keys(self::DAYS)[(int) date('N', (int) strtotime($isoDate)) - 1];
    }

    /**
     * Convertit une heure HH:MM ou HH:MM:SS en minutes depuis minuit.
     */
    public static function timeToMinutes(string $time): ?int
    {
        $trimmed = trim($time);
        if (!preg_match('/^([01]\d|2[0-3]):([0-5]\d)(?::([0-5]\d))?$/', $trimmed, $m)) {
            return null;
        }
        return ((int) $m[1]) * 60 + (int) $m[2];
    }

    /**
     * Formate une heure MySQL (HH:MM:SS) en HH:MM.
     */
    public static function formatTime(string $time): string
    {
        return substr(trim($time), 0, 5);
    }

    /**
     * Vérifie si deux intervalles horaires se chevauchent strictement.
     * startA < endB ET endA > startB : deux cours consécutifs retournent false.
     */
    public static function timesOverlap(string $startA, string $endA, string $startB, string $endB): bool
    {
        $sA = self::timeToMinutes($startA);
        $eA = self::timeToMinutes($endA);
        $sB = self::timeToMinutes($startB);
        $eB = self::timeToMinutes($endB);

        if ($sA === null || $eA === null || $sB === null || $eB === null) {
            return false;
        }

        return $sA < $eB && $eA > $sB;
    }

    /**
     * Validation pure des champs d'un créneau (testable sans base de données).
     *
     * @param array<string, mixed> $input
     * @return list<string>
     */
    public static function validateSlot(array $input): array
    {
        $errors = [];

        if ((int) ($input['staff_id'] ?? 0) <= 0) {
            $errors[] = 'L’enseignant est obligatoire.';
        }
        if ((int) ($input['subject_id'] ?? 0) <= 0) {
            $errors[] = 'La matière est obligatoire.';
        }

        $classLabel = trim((string) ($input['class_label'] ?? ''));
        if ($classLabel === '' || mb_strlen($classLabel, 'UTF-8') < 2) {
            $errors[] = 'La classe est obligatoire (2 caractères minimum).';
        } elseif (mb_strlen($classLabel, 'UTF-8') > 80) {
            $errors[] = 'La classe ne doit pas dépasser 80 caractères.';
        }

        $room = trim((string) ($input['room'] ?? ''));
        if ($room === '' || mb_strlen($room, 'UTF-8') < 2) {
            $errors[] = 'La salle est obligatoire (2 caractères minimum).';
        } elseif (mb_strlen($room, 'UTF-8') > 80) {
            $errors[] = 'La salle ne doit pas dépasser 80 caractères.';
        }

        $day = strtolower(trim((string) ($input['day'] ?? '')));
        if (!array_key_exists($day, self::DAYS)) {
            $errors[] = 'Le jour sélectionné est invalide.';
        }

        $start = self::timeToMinutes((string) ($input['start_time'] ?? ''));
        $end = self::timeToMinutes((string) ($input['end_time'] ?? ''));
        if ($start === null) {
            $errors[] = 'L’heure de début doit être au format HH:MM.';
        }
        if ($end === null) {
            $errors[] = 'L’heure de fin doit être au format HH:MM.';
        }
        if ($start !== null && $end !== null && $end <= $start) {
            $errors[] = 'L’heure de fin doit être strictement postérieure à l’heure de début.';
        }

        return $errors;
    }

    /**
     * Détection pure des conflits sur une liste de créneaux (enseignant, salle ou classe).
     *
     * @param list<array<string, mixed>> $existingSlots
     * @param array<string, mixed> $candidate
     * @return list<array{slot: array<string, mixed>, reasons: list<string>}>
     */
    public static function detectConflictsInMemory(array $existingSlots, array $candidate, int $excludeId = 0): array
    {
        $conflicts = [];
        $candDay = strtolower(trim((string) ($candidate['day'] ?? '')));
        $candStaff = (int) ($candidate['staff_id'] ?? 0);
        $candRoom = mb_strtolower(trim((string) ($candidate['room'] ?? '')), 'UTF-8');
        $candClass = mb_strtolower(trim((string) ($candidate['class_label'] ?? '')), 'UTF-8');
        $candStart = (string) ($candidate['start_time'] ?? '');
        $candEnd = (string) ($candidate['end_time'] ?? '');

        foreach ($existingSlots as $slot) {
            $slotId = (int) ($slot['timetable_id'] ?? 0);
            if ($excludeId > 0 && $slotId === $excludeId) {
                continue;
            }
            if (strtolower(trim((string) ($slot['day'] ?? ''))) !== $candDay) {
                continue;
            }
            if (!self::timesOverlap((string) ($slot['start_time'] ?? ''), (string) ($slot['end_time'] ?? ''), $candStart, $candEnd)) {
                continue;
            }

            $reasons = [];
            if ((int) ($slot['staff_id'] ?? 0) === $candStaff) {
                $reasons[] = 'enseignant déjà occupé';
            }
            if (mb_strtolower(trim((string) ($slot['room'] ?? '')), 'UTF-8') === $candRoom) {
                $reasons[] = 'salle déjà occupée';
            }
            if (mb_strtolower(trim((string) ($slot['class_label'] ?? '')), 'UTF-8') === $candClass) {
                $reasons[] = 'classe déjà occupée';
            }

            if ($reasons !== []) {
                $conflicts[] = ['slot' => $slot, 'reasons' => $reasons];
            }
        }

        return $conflicts;
    }

    /**
     * Recherche un conflit en base selon la requête exacte de la section 5.
     * Chaque paramètre nommé est unique (compatibilité ATTR_EMULATE_PREPARES = false).
     *
     * @param array<string, mixed> $candidate
     * @return list<array<string, mixed>>
     */
    public static function findConflicts(array $candidate, int $excludeId = 0): array
    {
        $pdo = Database::connection();
        $stmt = $pdo->prepare(
            'SELECT tt.timetable_id,
                    tt.staff_id,
                    tt.subject_id,
                    tt.class_label,
                    tt.day,
                    tt.start_time,
                    tt.end_time,
                    tt.room,
                    s.name AS staff_name,
                    sub.subject_name
             FROM timetables tt
             INNER JOIN staff s ON s.staff_id = tt.staff_id
             INNER JOIN subjects sub ON sub.subject_id = tt.subject_id
             WHERE tt.day = :day
               AND (
                   tt.staff_id = :staff_id
                   OR LOWER(tt.room) = LOWER(:room)
                   OR LOWER(tt.class_label) = LOWER(:class_label)
               )
               AND tt.start_time < :new_end
               AND tt.end_time > :new_start
               AND tt.timetable_id <> :current_id
             ORDER BY tt.start_time ASC'
        );

        $stmt->execute([
            'day' => strtolower(trim((string) $candidate['day'])),
            'staff_id' => (int) $candidate['staff_id'],
            'room' => trim((string) $candidate['room']),
            'class_label' => trim((string) $candidate['class_label']),
            'new_end' => self::formatTime((string) $candidate['end_time']) . ':00',
            'new_start' => self::formatTime((string) $candidate['start_time']) . ':00',
            'current_id' => $excludeId,
        ]);

        /** @var list<array<string, mixed>> $rows */
        $rows = $stmt->fetchAll();
        return $rows;
    }

    /**
     * Retourne les créneaux filtrés par enseignant, classe ou salle (EF-26).
     *
     * @return list<array<string, mixed>>
     */
    public static function listFiltered(string $view = 'all', string $value = '', ?int $restrictStaffId = null): array
    {
        $pdo = Database::connection();
        $clauses = [];
        $params = [];

        // Une restriction à 0 (compte sans dossier) ne doit retourner aucun créneau.
        if ($restrictStaffId !== null) {
            $clauses[] = 'tt.staff_id = :restrict_staff_id';
            $params['restrict_staff_id'] = $restrictStaffId;
        } elseif ($view === 'teacher' && $value !== '' && ctype_digit($value)) {
            $clauses[] = 'tt.staff_id = :staff_id';
            $params['staff_id'] = (int) $value;
        } elseif ($view === 'class' && trim($value) !== '') {
            $clauses[] = 'LOWER(tt.class_label) = LOWER(:class_label)';
            $params['class_label'] = trim($value);
        } elseif ($view === 'room' && trim($value) !== '') {
            $clauses[] = 'LOWER(tt.room) = LOWER(:room)';
            $params['room'] = trim($value);
        }

        $where = $clauses !== [] ? 'WHERE ' . implode(' AND ', $clauses) : '';

        $stmt = $pdo->prepare(
            "SELECT tt.timetable_id,
                    tt.staff_id,
                    tt.subject_id,
                    tt.class_label,
                    tt.day,
                    tt.start_time,
                    tt.end_time,
                    tt.room,
                    s.name AS staff_name,
                    sub.subject_name,
                    d.department_name
             FROM timetables tt
             INNER JOIN staff s ON s.staff_id = tt.staff_id
             INNER JOIN subjects sub ON sub.subject_id = tt.subject_id
             INNER JOIN departments d ON d.department_id = sub.department_id
             {$where}
             ORDER BY FIELD(tt.day, 'lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi', 'dimanche'),
                      tt.start_time ASC,
                      tt.class_label ASC"
        );
        $stmt->execute($params);

        /** @var list<array<string, mixed>> $rows */
        $rows = $stmt->fetchAll();
        return $rows;
    }

    /**
     * Regroupe une liste de créneaux par jour de la semaine pour le tableau HTML hebdomadaire.
     *
     * @param list<array<string, mixed>> $slots
     * @return array<string, list<array<string, mixed>>>
     */
    public static function groupByDay(array $slots): array
    {
        $grouped = [];
        foreach (array_keys(self::DAYS) as $dayKey) {
            $grouped[$dayKey] = [];
        }
        foreach ($slots as $slot) {
            $dayKey = strtolower((string) ($slot['day'] ?? ''));
            if (isset($grouped[$dayKey])) {
                $grouped[$dayKey][] = $slot;
            }
        }
        return $grouped;
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function findById(int $timetableId): ?array
    {
        $pdo = Database::connection();
        $stmt = $pdo->prepare(
            'SELECT tt.timetable_id,
                    tt.staff_id,
                    tt.subject_id,
                    tt.class_label,
                    tt.day,
                    tt.start_time,
                    tt.end_time,
                    tt.room,
                    s.name AS staff_name,
                    sub.subject_name
             FROM timetables tt
             INNER JOIN staff s ON s.staff_id = tt.staff_id
             INNER JOIN subjects sub ON sub.subject_id = tt.subject_id
             WHERE tt.timetable_id = :id
             LIMIT 1'
        );
        $stmt->execute(['id' => $timetableId]);
        $row = $stmt->fetch();
        return is_array($row) ? $row : null;
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function create(array $data): int
    {
        $pdo = Database::connection();
        $stmt = $pdo->prepare(
            'INSERT INTO timetables (staff_id, subject_id, class_label, day, start_time, end_time, room)
             VALUES (:staff_id, :subject_id, :class_label, :day, :start_time, :end_time, :room)'
        );
        $stmt->execute([
            'staff_id' => (int) $data['staff_id'],
            'subject_id' => (int) $data['subject_id'],
            'class_label' => trim((string) $data['class_label']),
            'day' => strtolower(trim((string) $data['day'])),
            'start_time' => self::formatTime((string) $data['start_time']) . ':00',
            'end_time' => self::formatTime((string) $data['end_time']) . ':00',
            'room' => trim((string) $data['room']),
        ]);
        return (int) $pdo->lastInsertId();
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function update(int $timetableId, array $data): void
    {
        $pdo = Database::connection();
        $stmt = $pdo->prepare(
            'UPDATE timetables
             SET staff_id = :staff_id,
                 subject_id = :subject_id,
                 class_label = :class_label,
                 day = :day,
                 start_time = :start_time,
                 end_time = :end_time,
                 room = :room
             WHERE timetable_id = :id'
        );
        $stmt->execute([
            'staff_id' => (int) $data['staff_id'],
            'subject_id' => (int) $data['subject_id'],
            'class_label' => trim((string) $data['class_label']),
            'day' => strtolower(trim((string) $data['day'])),
            'start_time' => self::formatTime((string) $data['start_time']) . ':00',
            'end_time' => self::formatTime((string) $data['end_time']) . ':00',
            'room' => trim((string) $data['room']),
            'id' => $timetableId,
        ]);
    }

    /**
     * Vérifie les conflits puis enregistre, sous verrou nommé : deux planifications
     * simultanées ne peuvent pas réserver la même ressource. Retourne les conflits éventuels.
     *
     * @param array<string, mixed> $data
     * @param string $role Rôle de l'auteur : seul ADMIN peut se passer d'affectation.
     * @return array{id: int, conflicts: list<array<string, mixed>>, assigned: bool, allowed: bool}
     */
    public static function saveIfFree(array $data, int $timetableId, string $role, callable $audit): array
    {
        return self::underLock(static function () use ($data, $timetableId, $role, $audit): array {
            // Transaction ouverte puis validée sous le verrou : la demande suivante voit ce créneau.
            return Database::transaction(static function () use ($data, $timetableId, $role, $audit): array {
                $assigned = TeachingAssignment::existsDuplicate(
                    (int) $data['staff_id'],
                    (int) $data['subject_id'],
                    (string) $data['class_label']
                );
                $allowed = TeachingAssignment::canPlanSlot($assigned, $role);
                $conflicts = self::findConflicts($data, $timetableId);
                if ($allowed && $conflicts === []) {
                    if ($timetableId > 0) {
                        self::update($timetableId, $data);
                    } else {
                        $timetableId = self::create($data);
                    }
                    $audit($timetableId, $assigned);
                }
                return [
                    'id' => $timetableId,
                    'conflicts' => $conflicts,
                    'assigned' => $assigned,
                    'allowed' => $allowed,
                ];
            });
        });
    }

    /**
     * Une seule planification, ou suppression d'affectation, à la fois : l'affectation contrôlée
     * ne peut pas disparaître pendant l'enregistrement du créneau.
     */
    public static function underLock(callable $work): mixed
    {
        $pdo = Database::connection();
        // Les verrous nommés sont communs à tout le serveur : le nom inclut la base.
        $lockName = "CONCAT(LEFT(DATABASE(), 40), '.timetables')";
        if ((int) $pdo->query("SELECT GET_LOCK({$lockName}, 10)")->fetchColumn() !== 1) {
            throw new \RuntimeException('Planification momentanément occupée. Réessayez.');
        }

        try {
            return $work();
        } finally {
            $pdo->query("SELECT RELEASE_LOCK({$lockName})")->fetchColumn();
        }
    }

    public static function delete(int $timetableId): bool
    {
        $pdo = Database::connection();
        $stmt = $pdo->prepare('DELETE FROM timetables WHERE timetable_id = :id');
        $stmt->execute(['id' => $timetableId]);
        return $stmt->rowCount() > 0;
    }

    /**
     * Listes distinctes pour les filtres EF-26.
     *
     * @return array{classes: list<string>, rooms: list<string>}
     */
    public static function filterOptions(): array
    {
        $pdo = Database::connection();
        $classesStmt = $pdo->query(
            'SELECT DISTINCT class_label FROM (
                SELECT class_label FROM timetables
                UNION
                SELECT class_label FROM teaching_assignments
             ) c ORDER BY class_label ASC'
        );
        $roomsStmt = $pdo->query('SELECT DISTINCT room FROM timetables ORDER BY room ASC');

        return [
            'classes' => array_values(array_map('strval', $classesStmt->fetchAll(PDO::FETCH_COLUMN))),
            'rooms' => array_values(array_map('strval', $roomsStmt->fetchAll(PDO::FETCH_COLUMN))),
        ];
    }
}
