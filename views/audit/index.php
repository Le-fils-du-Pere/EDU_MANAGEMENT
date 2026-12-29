<?php

declare(strict_types=1);

/**
 * Journal d'audit en lecture seule (EF-34, ADMIN uniquement).
 */
$listRows = is_array($rows ?? null) ? $rows : [];
$activeFilters = is_array($filters ?? null) ? $filters : [];
$actionOptions = is_array($actions ?? null) ? $actions : [];
$currentPage = (int) ($page ?? 1);
$totalPages = (int) ($pages ?? 1);
$totalItems = (int) ($total ?? 0);

$queryBase = static function (int $targetPage) use ($activeFilters): string {
    $params = array_filter([
        'q' => (string) ($activeFilters['q'] ?? ''),
        'action' => (string) ($activeFilters['action'] ?? ''),
        'entity' => (string) ($activeFilters['entity'] ?? ''),
        'page' => $targetPage > 1 ? (string) $targetPage : '',
    ], static fn (string $v): bool => $v !== '');

    return '/audit' . ($params !== [] ? '?' . http_build_query($params) : '');
};
?>
<section class="card" aria-labelledby="audit-filter-title">
  <div class="card-header">
    <div>
      <h2 id="audit-filter-title" class="card-title">Filtrer le journal d’audit</h2>
      <p class="card-subtitle"><?= e($totalItems) ?> entrée(s) · lecture seule, pagination par 25.</p>
    </div>
    <span class="badge badge-info">EF-34</span>
  </div>

  <form method="get" action="/audit" class="filter-bar">
    <div class="form-group">
      <label for="q">Recherche</label>
      <input type="search" id="q" name="q" value="<?= e($activeFilters['q'] ?? '') ?>" placeholder="Auteur, action ou détail">
    </div>

    <div class="form-group">
      <label for="action">Action</label>
      <select id="action" name="action">
        <option value="">Toutes les actions</option>
        <?php foreach ($actionOptions as $actionName): ?>
          <option value="<?= e($actionName) ?>"<?= ($activeFilters['action'] ?? '') === $actionName ? ' selected' : '' ?>>
            <?= e($actionName) ?>
          </option>
        <?php endforeach; ?>
      </select>
    </div>

    <div class="form-group">
      <label for="entity">Entité</label>
      <input type="text" id="entity" name="entity" value="<?= e($activeFilters['entity'] ?? '') ?>" placeholder="users, staff, routes…">
    </div>

    <div class="form-actions" style="padding-top: 0;">
      <button type="submit" class="btn btn-navy">Filtrer</button>
      <a href="/audit" class="btn btn-secondary">Réinitialiser</a>
    </div>
  </form>
</section>

<div class="table-wrapper">
  <table class="data-table">
    <thead>
      <tr>
        <th>Date et heure</th>
        <th>Auteur</th>
        <th>Action</th>
        <th>Objet</th>
        <th>Détails</th>
        <th>IP</th>
      </tr>
    </thead>
    <tbody>
      <?php if ($listRows === []): ?>
        <tr>
          <td colspan="6">Aucune entrée d’audit enregistrée pour ces critères.</td>
        </tr>
      <?php else: ?>
        <?php foreach ($listRows as $row): ?>
          <?php
          $act = (string) $row['action'];
          $badgeClass = match (true) {
              str_contains($act, 'locked'), str_contains($act, 'denied'), str_contains($act, 'failed') => 'badge-danger',
              str_contains($act, 'deactivated'), str_contains($act, 'expired'), str_contains($act, 'reset') => 'badge-warning',
              str_contains($act, 'success'), str_contains($act, 'created'), str_contains($act, 'activated') => 'badge-ok',
              default => 'badge-info',
          };
          ?>
          <tr>
            <td class="tabular-nums"><?= e($row['created_at']) ?></td>
            <td><?= e($row['author_username'] ?? 'Anonyme / système') ?></td>
            <td><span class="badge <?= e($badgeClass) ?>"><?= e($act) ?></span></td>
            <td>
              <?= e($row['entity']) ?><?php if (!empty($row['entity_id'])): ?> #<?= e($row['entity_id']) ?><?php endif; ?>
            </td>
            <td><?= e($row['details'] ?? '—') ?></td>
            <td class="tabular-nums"><?= e($row['ip'] ?? '—') ?></td>
          </tr>
        <?php endforeach; ?>
      <?php endif; ?>
    </tbody>
  </table>
</div>

<?php if ($totalPages > 1): ?>
  <nav class="pagination" aria-label="Pagination du journal d’audit">
    <span class="tabular-nums">Page <?= e($currentPage) ?> sur <?= e($totalPages) ?></span>
    <div class="pagination-links">
      <?php
      // Le journal grossit sans fin : première page, dernière page et voisines de la page courante.
      $window = array_unique([1, ...range(max(1, $currentPage - 2), min($totalPages, $currentPage + 2)), $totalPages]);
      ?>
      <?php foreach ($window as $p): ?>
        <a
          href="<?= e($queryBase($p)) ?>"
          class="page-link<?= $p === $currentPage ? ' is-current' : '' ?>"
          <?= $p === $currentPage ? 'aria-current="page"' : '' ?>
        ><?= e($p) ?></a>
      <?php endforeach; ?>
    </div>
  </nav>
<?php endif; ?>
