<?php

declare(strict_types=1);

use App\Models\LessonPlan;

/**
 * Liste filtrable et paginée des plans de cours (EF-27 et EF-28).
 */
$rows = is_array($rows ?? null) ? $rows : [];
$filters = is_array($filters ?? null) ? $filters : [];
$statusLabels = is_array($statusLabels ?? null) ? $statusLabels : LessonPlan::STATUS_LABELS;
$subjects = is_array($subjects ?? null) ? $subjects : [];
$staffOptions = is_array($staffOptions ?? null) ? $staffOptions : [];
$reviewer = !empty($isReviewer);
$allowCreate = !empty($canCreate);
$currentPage = (int) ($page ?? 1);
$totalPages = (int) ($pages ?? 1);
$totalRows = (int) ($total ?? count($rows));

$statusBadgeClass = static fn (string $s): string => match ($s) {
    'valide' => 'badge badge-ok',
    'soumis' => 'badge badge-info',
    'a_corriger' => 'badge badge-warning',
    default => 'badge badge-muted',
};
?>
<section class="card" aria-labelledby="lp-list-title">
  <div class="card-header">
    <div>
      <h2 id="lp-list-title" class="card-title"><?= $reviewer ? 'Plans de cours' : 'Mes plans de cours' ?></h2>
      <p class="card-subtitle">
        <?= e($totalRows) ?> plan(s)<?= $reviewer ? ' — vue complète de validation' : ' — restreint à vos plans personnels' ?>.
      </p>
    </div>
    <?php if ($allowCreate): ?>
      <a href="/lesson-plans/create" class="btn btn-primary">Nouveau plan de cours</a>
    <?php endif; ?>
  </div>

  <form method="get" action="/lesson-plans" class="filter-bar">
    <div class="form-group">
      <label for="lp-status">Statut</label>
      <select id="lp-status" name="status">
        <option value="">Tous</option>
        <?php foreach ($statusLabels as $key => $label): ?>
          <option value="<?= e($key) ?>"<?= ($filters['status'] ?? '') === $key ? ' selected' : '' ?>>
            <?= e($label) ?>
          </option>
        <?php endforeach; ?>
      </select>
    </div>

    <div class="form-group">
      <label for="lp-subject">Matière</label>
      <select id="lp-subject" name="subject_id">
        <option value="0">Toutes</option>
        <?php foreach ($subjects as $sub): ?>
          <option value="<?= e($sub['subject_id']) ?>"<?= (int) ($filters['subject_id'] ?? 0) === (int) $sub['subject_id'] ? ' selected' : '' ?>>
            <?= e($sub['subject_name']) ?>
          </option>
        <?php endforeach; ?>
      </select>
    </div>

    <?php if ($reviewer): ?>
      <div class="form-group">
        <label for="lp-staff">Enseignant</label>
        <select id="lp-staff" name="staff_id">
          <option value="0">Tous</option>
          <?php foreach ($staffOptions as $st): ?>
            <option value="<?= e($st['staff_id']) ?>"<?= (int) ($filters['staff_id'] ?? 0) === (int) $st['staff_id'] ? ' selected' : '' ?>>
              <?= e($st['name']) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>
    <?php endif; ?>

    <div class="form-actions" style="padding-top: 0;">
      <button type="submit" class="btn btn-navy">Filtrer</button>
      <a href="/lesson-plans" class="btn btn-secondary">Réinitialiser</a>
    </div>
  </form>

  <?php if ($rows === []): ?>
    <p class="form-hint">Aucun plan de cours ne correspond aux critères sélectionnés.</p>
  <?php else: ?>
    <div class="table-wrapper">
      <table class="data-table">
        <thead>
          <tr>
            <th>Date</th>
            <th>Thème</th>
            <th>Matière</th>
            <?php if ($reviewer): ?>
              <th>Enseignant</th>
            <?php endif; ?>
            <th>Statut</th>
            <th>Action</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($rows as $row): ?>
            <?php $st = (string) ($row['status'] ?? 'brouillon'); ?>
            <tr>
              <td class="tabular-nums"><?= e($row['date']) ?></td>
              <td><strong><?= e($row['topic']) ?></strong></td>
              <td><?= e($row['subject_name']) ?></td>
              <?php if ($reviewer): ?>
                <td><?= e($row['staff_name']) ?></td>
              <?php endif; ?>
              <td><span class="<?= e($statusBadgeClass($st)) ?>"><?= e(LessonPlan::statusLabel($st)) ?></span></td>
              <td>
                <a href="/lesson-plans/show?id=<?= e($row['plan_id']) ?>" class="btn btn-secondary btn-sm">Consulter</a>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>

  <?php if ($totalPages > 1): ?>
    <nav class="pagination" aria-label="Pagination des plans de cours">
      <div class="pagination-links">
        <?php for ($p = 1; $p <= $totalPages; $p++): ?>
          <?php $query = array_merge($filters, ['page' => $p]); ?>
          <a
            href="/lesson-plans?<?= e(http_build_query($query)) ?>"
            class="page-link<?= $p === $currentPage ? ' is-current' : '' ?>"
            <?= $p === $currentPage ? 'aria-current="page"' : '' ?>
          >
            <?= e($p) ?>
          </a>
        <?php endfor; ?>
      </div>
    </nav>
  <?php endif; ?>
</section>
