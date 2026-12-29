<?php

declare(strict_types=1);

/**
 * Liste et traitement des demandes de congé (EF-14 à EF-16).
 * Personne ne décide de sa propre demande de congé.
 */
$listRows = is_array($rows ?? null) ? $rows : [];
$activeFilters = is_array($filters ?? null) ? $filters : [];
$deptOptions = is_array($departments ?? null) ? $departments : [];
$labels = is_array($statusLabels ?? null) ? $statusLabels : [];
$managerMode = !empty($canDecide);
$actorStaffId = (int) ($ownStaffId ?? 0);
$currentPage = (int) ($page ?? 1);
$totalPages = (int) ($pages ?? 1);
$totalItems = (int) ($total ?? 0);

$badgeFor = static fn (string $status): string => match ($status) {
    'approuve' => 'badge-ok',
    'refuse' => 'badge-danger',
    'en_attente' => 'badge-warning',
    'annule' => 'badge-muted',
    default => 'badge-muted',
};

$queryBase = static function (int $targetPage) use ($activeFilters): string {
    $params = array_filter([
        'status' => (string) ($activeFilters['status'] ?? ''),
        'department_id' => !empty($activeFilters['department_id']) ? (string) $activeFilters['department_id'] : '',
        'page' => $targetPage > 1 ? (string) $targetPage : '',
    ], static fn (string $v): bool => $v !== '');

    return '/leaves' . ($params !== [] ? '?' . http_build_query($params) : '');
};
?>
<section class="card" aria-labelledby="leaves-filter-title">
  <div class="card-header">
    <div>
      <h2 id="leaves-filter-title" class="card-title"><?= e($managerMode ? 'Gestion des congés' : 'Mes demandes de congé') ?></h2>
      <p class="card-subtitle"><?= e($totalItems) ?> demande(s) · aucun chevauchement actif · personne ne décide de sa propre demande.</p>
    </div>
    <?php if ($actorStaffId > 0): ?>
      <a href="/leaves/create" class="btn btn-primary">Nouvelle demande</a>
    <?php endif; ?>
  </div>

  <form method="get" action="/leaves" class="filter-bar">
    <?php if ($managerMode): ?>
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

    <div class="form-actions" style="padding-top: 0;">
      <button type="submit" class="btn btn-navy">Filtrer</button>
      <a href="/leaves" class="btn btn-secondary">Réinitialiser</a>
    </div>
  </form>
</section>

<div class="table-wrapper">
  <table class="data-table">
    <thead>
      <tr>
        <?php if ($managerMode): ?>
          <th>Demandeur</th>
          <th>Département</th>
        <?php endif; ?>
        <th>Période</th>
        <th>Motif</th>
        <th>Statut</th>
        <th>Décision</th>
        <th class="text-right">Actions</th>
      </tr>
    </thead>
    <tbody>
      <?php if ($listRows === []): ?>
        <tr>
          <td colspan="<?= $managerMode ? 7 : 5 ?>">Aucune demande de congé enregistrée.</td>
        </tr>
      <?php else: ?>
        <?php foreach ($listRows as $row): ?>
          <?php
          $leaveId = (int) $row['leave_id'];
          $reqStaffId = (int) $row['staff_id'];
          $status = (string) $row['status'];
          $isOwn = $actorStaffId > 0 && $actorStaffId === $reqStaffId;
          $isPending = $status === 'en_attente';
          ?>
          <tr>
            <?php if ($managerMode): ?>
              <td><strong><?= e($row['staff_name']) ?></strong></td>
              <td><?= e($row['department_name']) ?></td>
            <?php endif; ?>
            <td class="tabular-nums">
              <?= e($row['start_date']) ?> → <?= e($row['end_date']) ?>
            </td>
            <td><?= e($row['reason']) ?></td>
            <td>
              <span class="badge <?= e($badgeFor($status)) ?>"><?= e($labels[$status] ?? $status) ?></span>
            </td>
            <td>
              <?php if (!empty($row['decided_by_username'])): ?>
                <?= e($row['decided_by_username']) ?><br>
                <span class="form-hint tabular-nums"><?= e($row['decided_at'] ?? '') ?></span>
              <?php else: ?>
                <span class="form-hint">—</span>
              <?php endif; ?>
            </td>
            <td class="text-right">
              <div style="display: inline-flex; flex-wrap: wrap; gap: 0.35rem; justify-content: flex-end;">
                <?php if ($isPending && $managerMode && !$isOwn): ?>
                  <form method="post" action="/leaves/decide" style="display: inline;">
                    <input type="hidden" name="csrf_token" value="<?= e($csrfToken ?? '') ?>">
                    <input type="hidden" name="leave_id" value="<?= e($leaveId) ?>">
                    <input type="hidden" name="decision" value="approuve">
                    <button type="submit" class="btn btn-teal btn-sm">Approuver</button>
                  </form>
                  <form method="post" action="/leaves/decide" style="display: inline;">
                    <input type="hidden" name="csrf_token" value="<?= e($csrfToken ?? '') ?>">
                    <input type="hidden" name="leave_id" value="<?= e($leaveId) ?>">
                    <input type="hidden" name="decision" value="refuse">
                    <button type="submit" class="btn btn-danger btn-sm">Refuser</button>
                  </form>
                <?php elseif ($isPending && $managerMode && $isOwn): ?>
                  <span class="form-hint">Auto-décision interdite</span>
                <?php endif; ?>

                <?php if ($isPending && $isOwn): ?>
                  <form method="post" action="/leaves/cancel" style="display: inline;">
                    <input type="hidden" name="csrf_token" value="<?= e($csrfToken ?? '') ?>">
                    <input type="hidden" name="leave_id" value="<?= e($leaveId) ?>">
                    <button type="submit" class="btn btn-secondary btn-sm">Annuler</button>
                  </form>
                <?php endif; ?>

                <?php if (!$isPending): ?>
                  <span class="form-hint">Clôturée</span>
                <?php endif; ?>
              </div>
            </td>
          </tr>
        <?php endforeach; ?>
      <?php endif; ?>
    </tbody>
  </table>
</div>

<?php if ($totalPages > 1): ?>
  <nav class="pagination" aria-label="Pagination des congés">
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
