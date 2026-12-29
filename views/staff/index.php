<?php

declare(strict_types=1);

/**
 * Liste paginée (25 par page) des dossiers du personnel (EF-09 à EF-11).
 * Accessible en gestion à ADMIN et ADMINISTRATIF.
 */
$listRows = is_array($rows ?? null) ? $rows : [];
$activeFilters = is_array($filters ?? null) ? $filters : [];
$deptOptions = is_array($departments ?? null) ? $departments : [];
$currentPage = (int) ($page ?? 1);
$totalPages = (int) ($pages ?? 1);
$totalItems = (int) ($total ?? 0);

$queryBase = static function (int $targetPage) use ($activeFilters): string {
    $params = array_filter([
        'q' => (string) ($activeFilters['q'] ?? ''),
        'department_id' => !empty($activeFilters['department_id']) ? (string) $activeFilters['department_id'] : '',
        'status' => (string) ($activeFilters['status'] ?? ''),
        'page' => $targetPage > 1 ? (string) $targetPage : '',
    ], static fn (string $v): bool => $v !== '');

    return '/staff' . ($params !== [] ? '?' . http_build_query($params) : '');
};
?>
<section class="card" aria-labelledby="staff-filter-title">
  <div class="card-header">
    <div>
      <h2 id="staff-filter-title" class="card-title">Filtrer le personnel</h2>
      <p class="card-subtitle"><?= e($totalItems) ?> dossier(s) · pagination par 25 · archivage sans suppression.</p>
    </div>
    <a href="/staff/create" class="btn btn-primary">Nouveau dossier</a>
  </div>

  <form method="get" action="/staff" class="filter-bar">
    <div class="form-group">
      <label for="q">Recherche</label>
      <input
        type="search"
        id="q"
        name="q"
        value="<?= e($activeFilters['q'] ?? '') ?>"
        placeholder="Nom, e-mail ou fonction"
      >
    </div>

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

    <div class="form-group">
      <label for="status">Statut</label>
      <select id="status" name="status">
        <option value="">Tous</option>
        <option value="actif"<?= ($activeFilters['status'] ?? '') === 'actif' ? ' selected' : '' ?>>Actif</option>
        <option value="inactif"<?= ($activeFilters['status'] ?? '') === 'inactif' ? ' selected' : '' ?>>Archivé (inactif)</option>
      </select>
    </div>

    <div class="form-actions" style="padding-top: 0;">
      <button type="submit" class="btn btn-navy">Filtrer</button>
      <a href="/staff" class="btn btn-secondary">Réinitialiser</a>
    </div>
  </form>
</section>

<div class="table-wrapper">
  <table class="data-table">
    <thead>
      <tr>
        <th>Nom et e-mail</th>
        <th>Fonction</th>
        <th>Département</th>
        <th>Compte lié</th>
        <th>Statut</th>
        <th class="text-right">Actions</th>
      </tr>
    </thead>
    <tbody>
      <?php if ($listRows === []): ?>
        <tr>
          <td colspan="6">Aucun dossier ne correspond aux critères sélectionnés.</td>
        </tr>
      <?php else: ?>
        <?php foreach ($listRows as $row): ?>
          <?php
          $staffId = (int) $row['staff_id'];
          $isActive = (string) $row['status'] === 'actif';
          ?>
          <tr>
            <td>
              <a href="/staff/show?id=<?= e($staffId) ?>"><strong><?= e($row['name']) ?></strong></a><br>
              <span class="form-hint"><?= e($row['email']) ?></span>
            </td>
            <td><?= e($row['position']) ?></td>
            <td><?= e($row['department_name']) ?></td>
            <td>
              <?php if (!empty($row['linked_username'])): ?>
                <span class="badge badge-info"><?= e($row['linked_username']) ?></span>
              <?php else: ?>
                <span class="form-hint">Non lié</span>
              <?php endif; ?>
            </td>
            <td>
              <?php if ($isActive): ?>
                <span class="badge badge-ok">Actif</span>
              <?php else: ?>
                <span class="badge badge-muted">Archivé</span>
              <?php endif; ?>
            </td>
            <td class="text-right">
              <div style="display: inline-flex; flex-wrap: wrap; gap: 0.35rem; justify-content: flex-end;">
                <a href="/staff/show?id=<?= e($staffId) ?>" class="btn btn-secondary btn-sm">Voir</a>
                <a href="/staff/edit?id=<?= e($staffId) ?>" class="btn btn-secondary btn-sm">Modifier</a>
                <form method="post" action="/staff/archive" style="display: inline;">
                  <input type="hidden" name="csrf_token" value="<?= e($csrfToken ?? '') ?>">
                  <input type="hidden" name="staff_id" value="<?= e($staffId) ?>">
                  <button type="submit" class="btn <?= $isActive ? 'btn-danger' : 'btn-teal' ?> btn-sm">
                    <?= $isActive ? 'Archiver' : 'Réactiver' ?>
                  </button>
                </form>
              </div>
            </td>
          </tr>
        <?php endforeach; ?>
      <?php endif; ?>
    </tbody>
  </table>
</div>

<?php if ($totalPages > 1): ?>
  <nav class="pagination" aria-label="Pagination du personnel">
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
