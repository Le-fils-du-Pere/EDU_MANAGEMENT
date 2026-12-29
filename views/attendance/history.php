<?php

declare(strict_types=1);

/**
 * Historique paginé des présences (EF-12, EF-13).
 * Vue personnelle pour PEDAGOGIQUE/COORDINATEUR, filtrable globalement pour ADMIN/ADMINISTRATIF.
 */
$listRows = is_array($rows ?? null) ? $rows : [];
$activeFilters = is_array($filters ?? null) ? $filters : [];
$deptOptions = is_array($departments ?? null) ? $departments : [];
$labels = is_array($statusLabels ?? null) ? $statusLabels : [];
$isManager = !empty($canManage);
$linked = !empty($hasLinkedStaff);
$currentPage = (int) ($page ?? 1);
$totalPages = (int) ($pages ?? 1);
$totalItems = (int) ($total ?? 0);

$badgeFor = static fn (string $status): string => match ($status) {
    'present' => 'badge-ok',
    'absent' => 'badge-danger',
    'retard' => 'badge-warning',
    'excuse' => 'badge-info',
    default => 'badge-muted',
};

$queryBase = static function (int $targetPage) use ($activeFilters): string {
    $params = array_filter([
        'staff_id' => !empty($activeFilters['staff_id']) ? (string) $activeFilters['staff_id'] : '',
        'department_id' => !empty($activeFilters['department_id']) ? (string) $activeFilters['department_id'] : '',
        'status' => (string) ($activeFilters['status'] ?? ''),
        'from' => (string) ($activeFilters['from'] ?? ''),
        'to' => (string) ($activeFilters['to'] ?? ''),
        'page' => $targetPage > 1 ? (string) $targetPage : '',
    ], static fn (string $v): bool => $v !== '');

    return '/attendance/history' . ($params !== [] ? '?' . http_build_query($params) : '');
};
?>
<?php if (!$isManager && !$linked): ?>
  <section class="card">
    <p>Votre compte n’est actuellement lié à aucun dossier du personnel. Contactez l’administrateur pour consulter vos présences.</p>
  </section>
<?php else: ?>
  <section class="card" aria-labelledby="history-filter-title">
    <div class="card-header">
      <div>
        <h2 id="history-filter-title" class="card-title"><?= e($isManager ? 'Filtrer l’historique' : 'Filtrer mes présences') ?></h2>
        <p class="card-subtitle"><?= e($totalItems) ?> enregistrement(s) · pagination par 25.</p>
      </div>
      <?php if ($isManager): ?>
        <a href="/attendance" class="btn btn-primary">Saisie groupée</a>
      <?php endif; ?>
    </div>

    <form method="get" action="/attendance/history" class="filter-bar">
      <?php if (!empty($activeFilters['staff_id'])): ?>
        <input type="hidden" name="staff_id" value="<?= e($activeFilters['staff_id']) ?>">
      <?php endif; ?>

      <?php if ($isManager): ?>
        <div class="form-group">
          <label for="department_id">Département</label>
          <select id="department_id" name="department_id">
            <option value="">Tous les départements</option>
            <?php foreach ($deptOptions as $dept): ?>
              <option
                value="<?= e($dept['department_id']) ?>"
                <?= (int) ($activeFilters['department_id'] ?? 0) === (int) $dept['department_id'] ? ' selected' : '' ?>
              ><?= e($dept['department_name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
      <?php endif; ?>

      <div class="form-group">
        <label for="status">Statut</label>
        <select id="status" name="status">
          <option value="">Tous</option>
          <?php foreach ($labels as $code => $label): ?>
            <option value="<?= e($code) ?>"<?= ($activeFilters['status'] ?? '') === $code ? ' selected' : '' ?>>
              <?= e($label) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>

      <div class="form-group">
        <label for="from">Du</label>
        <input type="date" id="from" name="from" value="<?= e($activeFilters['from'] ?? '') ?>">
      </div>

      <div class="form-group">
        <label for="to">Au</label>
        <input type="date" id="to" name="to" value="<?= e($activeFilters['to'] ?? '') ?>">
      </div>

      <div class="form-actions" style="padding-top: 0;">
        <button type="submit" class="btn btn-navy">Filtrer</button>
        <a href="/attendance/history" class="btn btn-secondary">Réinitialiser</a>
      </div>
    </form>
  </section>

  <div class="table-wrapper">
    <table class="data-table">
      <thead>
        <tr>
          <th>Date</th>
          <?php if ($isManager): ?>
            <th>Personnel</th>
            <th>Département</th>
          <?php endif; ?>
          <th>Statut</th>
          <th>Observation</th>
          <th>Saisi par</th>
        </tr>
      </thead>
      <tbody>
        <?php if ($listRows === []): ?>
          <tr>
            <td colspan="<?= $isManager ? 6 : 4 ?>">Aucune présence enregistrée pour cette période.</td>
          </tr>
        <?php else: ?>
          <?php foreach ($listRows as $row): ?>
            <?php $st = (string) $row['status']; ?>
            <tr>
              <td class="tabular-nums"><?= e($row['date']) ?></td>
              <?php if ($isManager): ?>
                <td><strong><?= e($row['staff_name']) ?></strong></td>
                <td><?= e($row['department_name']) ?></td>
              <?php endif; ?>
              <td>
                <span class="badge <?= e($badgeFor($st)) ?>"><?= e($labels[$st] ?? $st) ?></span>
              </td>
              <td><?= e(($row['note'] ?? '') !== '' ? $row['note'] : '—') ?></td>
              <td><?= e($row['recorded_by_username'] ?? '—') ?></td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>

  <?php if ($totalPages > 1): ?>
    <nav class="pagination" aria-label="Pagination des présences">
      <span class="tabular-nums">Page <?= e($currentPage) ?> sur <?= e($totalPages) ?></span>
      <div class="pagination-links">
        <?php for ($p = 1; $p <= $totalPages; $p++): ?>
          <a
            href="<?= e($queryBase($p)) ?>"
            class="page-link<?= $p === $currentPage ? ' is-current' : '' ?>"
            <?= $p === $currentPage ? 'aria-current="page"' : '' ?>
          ><?= e($p) ?></a>
        <?php endfor; ?>
      </div>
    </nav>
  <?php endif; ?>
<?php endif; ?>
