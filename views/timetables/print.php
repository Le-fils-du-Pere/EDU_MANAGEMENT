<?php

declare(strict_types=1);

use App\Models\Timetable;

/**
 * Version imprimable dédiée de l'emploi du temps hebdomadaire (EF-26).
 * Aucun JavaScript : utilisez la fonction Imprimer du navigateur (Ctrl+P / Cmd+P).
 */
$pageTitle = (string) ($title ?? 'Emploi du temps imprimable');
$pageSubtitle = (string) ($subtitle ?? '');
$dayLabels = is_array($days ?? null) ? $days : Timetable::DAYS;
$groupedSlots = is_array($grouped ?? null) ? $grouped : [];
?>
<!doctype html>
<html lang="fr">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= e($pageTitle) ?></title>
  <link rel="stylesheet" href="/assets/css/style.css">
</head>
<body style="background: #FFFFFF; color: #13294B; padding: 1.5rem;">
  <div class="no-print" style="margin-bottom: 1rem; display: flex; justify-content: space-between; align-items: center; gap: 1rem;">
    <a href="/timetables" class="btn btn-secondary">Retour à l’emploi du temps</a>
    <span class="form-hint">Utilisez Ctrl+P (ou Cmd+P) pour imprimer ou enregistrer en PDF.</span>
  </div>

  <?= \App\Core\View::render('partials/print_header', ['title' => $pageTitle, 'subtitle' => $pageSubtitle]) ?>

  <table class="data-table" style="width: 100%; border-collapse: collapse;">
    <thead>
      <tr>
        <?php foreach ($dayLabels as $dayKey => $dayLabel): ?>
          <?php if ($dayKey === 'dimanche' && empty($groupedSlots[$dayKey])) { continue; } ?>
          <th><?= e($dayLabel) ?></th>
        <?php endforeach; ?>
      </tr>
    </thead>
    <tbody>
      <tr>
        <?php foreach ($dayLabels as $dayKey => $dayLabel): ?>
          <?php if ($dayKey === 'dimanche' && empty($groupedSlots[$dayKey])) { continue; } ?>
          <?php $daySlots = $groupedSlots[$dayKey] ?? []; ?>
          <td style="vertical-align: top; border: 1px solid #CBD5E1; padding: 0.5rem;">
            <?php if ($daySlots === []): ?>
              <span style="color: #94A3B8; font-size: 0.8rem;">—</span>
            <?php else: ?>
              <?php foreach ($daySlots as $slot): ?>
                <div style="border: 1px solid #CBD5E1; border-radius: 4px; padding: 0.35rem 0.45rem; margin-bottom: 0.4rem;">
                  <div class="tabular-nums" style="font-weight: 700; font-size: 0.78rem;">
                    <?= e(Timetable::formatTime((string) $slot['start_time'])) ?>–<?= e(Timetable::formatTime((string) $slot['end_time'])) ?>
                  </div>
                  <div style="font-weight: 600; font-size: 0.82rem;"><?= e($slot['subject_name']) ?></div>
                  <div style="font-size: 0.75rem;"><?= e($slot['class_label']) ?> · <?= e($slot['room']) ?></div>
                  <div style="font-size: 0.72rem; color: #475569;"><?= e($slot['staff_name']) ?></div>
                </div>
              <?php endforeach; ?>
            <?php endif; ?>
          </td>
        <?php endforeach; ?>
      </tr>
    </tbody>
  </table>
</body>
</html>
