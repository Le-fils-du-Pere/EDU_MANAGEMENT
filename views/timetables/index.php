<?php

declare(strict_types=1);

use App\Models\Timetable;

/**
 * Vue hebdomadaire en tableau HTML des emplois du temps (EF-25 et EF-26).
 * Filtrage par enseignant, classe ou salle ; impression via /timetables/print (zéro JS).
 */
$dayLabels = is_array($days ?? null) ? $days : Timetable::DAYS;
$groupedSlots = is_array($grouped ?? null) ? $grouped : [];
$allSlots = is_array($slots ?? null) ? $slots : [];
$staffList = is_array($staffOptions ?? null) ? $staffOptions : [];
$classList = is_array($classes ?? null) ? $classes : [];
$roomList = is_array($rooms ?? null) ? $rooms : [];
$isManager = !empty($canManage);
$selfScoped = !empty($isSelfScoped);
$currentView = (string) ($view ?? 'all');
$currentValue = (string) ($value ?? '');

$printUrl = '/timetables/print' . ($currentView !== 'all' ? '?' . http_build_query(['view' => $currentView, 'value' => $currentValue]) : '');
?>
<section class="card no-print" aria-labelledby="tt-filter-title">
  <div class="card-header">
    <div>
      <h2 id="tt-filter-title" class="card-title">Emploi du temps hebdomadaire</h2>
      <p class="card-subtitle">
        <?= e(count($allSlots)) ?> créneau(x) · aucun chevauchement toléré (enseignant, salle, classe).
      </p>
    </div>
    <div style="display: flex; flex-wrap: wrap; gap: 0.5rem;">
      <a href="<?= e($printUrl) ?>" class="btn btn-secondary">Version imprimable</a>
      <?php if ($isManager): ?>
        <a href="/timetables/create" class="btn btn-primary">Planifier un créneau</a>
      <?php endif; ?>
    </div>
  </div>

  <?php if (!$selfScoped): ?>
    <form method="get" action="/timetables" class="filter-bar">
      <div class="form-group">
        <label for="view">Type de vue</label>
        <select id="view" name="view">
          <option value="all"<?= $currentView === 'all' ? ' selected' : '' ?>>Vue globale</option>
          <option value="teacher"<?= $currentView === 'teacher' ? ' selected' : '' ?>>Par enseignant</option>
          <option value="class"<?= $currentView === 'class' ? ' selected' : '' ?>>Par classe</option>
          <option value="room"<?= $currentView === 'room' ? ' selected' : '' ?>>Par salle</option>
        </select>
      </div>

      <div class="form-group">
        <label for="value">Cible (ID enseignant, classe ou salle)</label>
        <input
          type="text"
          id="value"
          name="value"
          value="<?= e($currentValue) ?>"
          list="tt-targets"
          placeholder="Ex. DEV-1A, Salle B1 ou 4"
        >
        <datalist id="tt-targets">
          <?php foreach ($classList as $c): ?>
            <option value="<?= e($c) ?>">Classe</option>
          <?php endforeach; ?>
          <?php foreach ($roomList as $r): ?>
            <option value="<?= e($r) ?>">Salle</option>
          <?php endforeach; ?>
          <?php foreach ($staffList as $st): ?>
            <option value="<?= e($st['staff_id']) ?>"><?= e($st['name']) ?></option>
          <?php endforeach; ?>
        </datalist>
      </div>

      <div class="form-actions" style="padding-top: 0;">
        <button type="submit" class="btn btn-navy">Afficher</button>
        <?php if ($currentView !== 'all' || $currentValue !== ''): ?>
          <a href="/timetables" class="btn btn-secondary">Tout voir</a>
        <?php endif; ?>
      </div>
    </form>
  <?php else: ?>
    <p class="form-hint">Vue restreinte à votre emploi du temps personnel.</p>
  <?php endif; ?>
</section>

<section class="card" aria-labelledby="tt-grid-title">
  <div class="card-header">
    <h2 id="tt-grid-title" class="card-title">Grille de la semaine</h2>
  </div>
  <div class="table-wrapper">
    <table class="data-table">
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
            <td style="vertical-align: top; min-width: 150px;">
              <?php if ($daySlots === []): ?>
                <span class="form-hint">—</span>
              <?php else: ?>
                <?php foreach ($daySlots as $slot): ?>
                  <div style="border: 1px solid #DCE3EE; border-radius: 6px; padding: 0.45rem 0.55rem; margin-bottom: 0.45rem; background: #F8FAFC;">
                    <div class="tabular-nums" style="font-weight: 600; font-size: 0.78rem; color: #13294B;">
                      <?= e(Timetable::formatTime((string) $slot['start_time'])) ?>–<?= e(Timetable::formatTime((string) $slot['end_time'])) ?>
                    </div>
                    <div style="font-size: 0.82rem; font-weight: 600; color: #2F6DB5;">
                      <?= e($slot['subject_name']) ?>
                    </div>
                    <div style="font-size: 0.75rem; color: #475569;">
                      <?= e($slot['class_label']) ?> · <?= e($slot['room']) ?><br>
                      <?= e($slot['staff_name']) ?>
                    </div>
                  </div>
                <?php endforeach; ?>
              <?php endif; ?>
            </td>
          <?php endforeach; ?>
        </tr>
      </tbody>
    </table>
  </div>
</section>

<div class="table-wrapper no-print">
  <table class="data-table">
    <thead>
      <tr>
        <th>Jour</th>
        <th>Horaire</th>
        <th>Matière</th>
        <th>Enseignant</th>
        <th>Classe</th>
        <th>Salle</th>
        <?php if ($isManager): ?>
          <th class="text-right">Actions</th>
        <?php endif; ?>
      </tr>
    </thead>
    <tbody>
      <?php if ($allSlots === []): ?>
        <tr>
          <td colspan="<?= $isManager ? 7 : 6 ?>">Aucun créneau planifié pour cette sélection.</td>
        </tr>
      <?php else: ?>
        <?php foreach ($allSlots as $slot): ?>
          <?php $slotId = (int) $slot['timetable_id']; ?>
          <tr>
            <td><?= e($dayLabels[strtolower((string) $slot['day'])] ?? $slot['day']) ?></td>
            <td class="tabular-nums">
              <?= e(Timetable::formatTime((string) $slot['start_time'])) ?>–<?= e(Timetable::formatTime((string) $slot['end_time'])) ?>
            </td>
            <td><strong><?= e($slot['subject_name']) ?></strong></td>
            <td><?= e($slot['staff_name']) ?></td>
            <td><span class="badge badge-info"><?= e($slot['class_label']) ?></span></td>
            <td><?= e($slot['room']) ?></td>
            <?php if ($isManager): ?>
              <td class="text-right">
                <div style="display: inline-flex; flex-wrap: wrap; gap: 0.35rem; justify-content: flex-end;">
                  <a href="/timetables/edit?id=<?= e($slotId) ?>" class="btn btn-secondary btn-sm">Modifier</a>
                  <form method="post" action="/timetables/delete" style="display: inline;">
                    <input type="hidden" name="csrf_token" value="<?= e($csrfToken ?? '') ?>">
                    <input type="hidden" name="timetable_id" value="<?= e($slotId) ?>">
                    <button type="submit" class="btn btn-danger btn-sm">Supprimer</button>
                  </form>
                </div>
              </td>
            <?php endif; ?>
          </tr>
        <?php endforeach; ?>
      <?php endif; ?>
    </tbody>
  </table>
</div>
