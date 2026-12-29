<?php

declare(strict_types=1);

/**
 * Saisie groupée des présences par date et département (EF-12, EF-13).
 * Aucun JavaScript ; toutes les données sont échappées via e().
 */
$deptOptions = is_array($departments ?? null) ? $departments : [];
$sheetRows = is_array($rows ?? null) ? $rows : [];
$labels = is_array($statusLabels ?? null) ? $statusLabels : [];
$dateValue = (string) ($selectedDate ?? date('Y-m-d'));
$maxDate = (string) ($today ?? date('Y-m-d'));
$deptId = (int) ($selectedDeptId ?? 0);
$lockedId = (int) ($lockedStaffId ?? 0);
$hasEditableRow = array_filter($sheetRows, static fn (array $row): bool => (int) $row['staff_id'] !== $lockedId) !== [];
?>
<section class="card" aria-labelledby="attendance-filter-title">
  <div class="card-header">
    <div>
      <h2 id="attendance-filter-title" class="card-title">Saisie groupée des présences</h2>
      <p class="card-subtitle">Une seule ligne par personne et par date · aucune date future autorisée · corrections journalisées.</p>
    </div>
    <a href="/attendance/history" class="btn btn-secondary">Historique complet</a>
  </div>

  <form method="get" action="/attendance" class="filter-bar">
    <div class="form-group">
      <label for="date">Date</label>
      <input
        type="date"
        id="date"
        name="date"
        value="<?= e($dateValue) ?>"
        max="<?= e($maxDate) ?>"
        required
      >
    </div>

    <div class="form-group">
      <label for="department_id">Département</label>
      <select id="department_id" name="department_id" required>
        <?php foreach ($deptOptions as $dept): ?>
          <option
            value="<?= e($dept['department_id']) ?>"
            <?= $deptId === (int) $dept['department_id'] ? ' selected' : '' ?>
          ><?= e($dept['department_name']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>

    <div class="form-actions" style="padding-top: 0;">
      <button type="submit" class="btn btn-navy">Charger la feuille</button>
    </div>
  </form>
</section>

<form method="post" action="/attendance/save">
  <input type="hidden" name="csrf_token" value="<?= e($csrfToken ?? '') ?>">
  <input type="hidden" name="date" value="<?= e($dateValue) ?>">
  <input type="hidden" name="department_id" value="<?= e($deptId) ?>">

  <div class="table-wrapper">
    <table class="data-table">
      <thead>
        <tr>
          <th>Agent / formateur</th>
          <th>Fonction</th>
          <th>Statut du <?= e($dateValue) ?></th>
          <th>Observation (facultatif)</th>
          <th>Dernière saisie</th>
        </tr>
      </thead>
      <tbody>
        <?php if ($sheetRows === []): ?>
          <tr>
            <td colspan="5">Aucun membre du personnel actif dans ce département.</td>
          </tr>
        <?php else: ?>
          <?php foreach ($sheetRows as $row): ?>
            <?php
            $staffId = (int) $row['staff_id'];
            $currentStatus = (string) ($row['status'] ?? 'present');
            $hasRecorded = !empty($row['attendance_id']);
            ?>
            <tr>
              <td>
                <a href="/attendance/history?staff_id=<?= e($staffId) ?>"><strong><?= e($row['name']) ?></strong></a>
              </td>
              <td><?= e($row['position']) ?></td>
              <?php if ($staffId === $lockedId): ?>
              <td><?= $hasRecorded ? e($labels[$currentStatus] ?? $currentStatus) : '<span class="form-hint">Non saisi</span>' ?></td>
              <td>
                <?= e($row['note'] ?? '') ?>
                <span class="form-hint">Votre présence est saisie par un collègue habilité ou par la direction.</span>
              </td>
              <?php else: ?>
              <td>
                <label class="sr-only" for="status-<?= e($staffId) ?>">Statut pour <?= e($row['name']) ?></label>
                <select id="status-<?= e($staffId) ?>" name="entries[<?= e($staffId) ?>][status]" required>
                  <?php foreach ($labels as $code => $label): ?>
                    <option value="<?= e($code) ?>"<?= $currentStatus === $code ? ' selected' : '' ?>>
                      <?= e($label) ?>
                    </option>
                  <?php endforeach; ?>
                </select>
              </td>
              <td>
                <label class="sr-only" for="note-<?= e($staffId) ?>">Observation pour <?= e($row['name']) ?></label>
                <input
                  type="text"
                  id="note-<?= e($staffId) ?>"
                  name="entries[<?= e($staffId) ?>][note]"
                  value="<?= e($row['note'] ?? '') ?>"
                  maxlength="255"
                  placeholder="Justification, heure d’arrivée…"
                >
              </td>
              <?php endif; ?>
              <td>
                <?php if ($hasRecorded): ?>
                  <span class="badge badge-info"><?= e($row['recorded_by_username'] ?? 'Enregistré') ?></span>
                <?php else: ?>
                  <span class="form-hint">Non saisi</span>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>

  <?php if ($hasEditableRow): ?>
    <div class="form-actions" style="margin-top: 1rem;">
      <button type="submit" class="btn btn-primary">Enregistrer les présences (transaction)</button>
      <a href="/attendance/history?department_id=<?= e($deptId) ?>" class="btn btn-secondary">Voir l’historique du département</a>
    </div>
  <?php endif; ?>
</form>
