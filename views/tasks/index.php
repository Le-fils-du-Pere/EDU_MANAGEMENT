<?php

declare(strict_types=1);

/**
 * Liste filtrable et paginée (25 par page) des tâches (EF-17 à EF-22).
 * Aucun JavaScript ; barres d'avancement purement CSS.
 */
$listRows = is_array($rows ?? null) ? $rows : [];
$activeFilters = is_array($filters ?? null) ? $filters : [];
$deptOptions = is_array($departments ?? null) ? $departments : [];
$staffList = is_array($staffOptions ?? null) ? $staffOptions : [];
$sLabels = is_array($statusLabels ?? null) ? $statusLabels : [];
$pLabels = is_array($priorityLabels ?? null) ? $priorityLabels : [];
$allowCreate = !empty($canCreate);
$refToday = (string) ($today ?? date('Y-m-d'));
$currentPage = (int) ($page ?? 1);
$totalPages = (int) ($pages ?? 1);
$totalItems = (int) ($total ?? 0);

$statusBadge = static fn (string $st): string => match ($st) {
    'validee' => 'badge-ok',
    'terminee' => 'badge-info',
    'en_cours' => 'badge-warning',
    'annulee' => 'badge-muted',
    default => 'badge-muted',
};

$priorityBadge = static fn (string $pr): string => match ($pr) {
    'urgente' => 'badge-danger',
    'haute' => 'badge-warning',
    'normale' => 'badge-info',
    default => 'badge-muted',
};

$queryBase = static function (int $targetPage) use ($activeFilters): string {
    $params = array_filter([
        'status' => (string) ($activeFilters['status'] ?? ''),
        'assigned_to' => !empty($activeFilters['assigned_to']) ? (string) $activeFilters['assigned_to'] : '',
        'department_id' => !empty($activeFilters['department_id']) ? (string) $activeFilters['department_id'] : '',
        'priority' => (string) ($activeFilters['priority'] ?? ''),
        'from' => (string) ($activeFilters['from'] ?? ''),
        'to' => (string) ($activeFilters['to'] ?? ''),
        'overdue' => !empty($activeFilters['overdue']) ? '1' : '',
        'page' => $targetPage > 1 ? (string) $targetPage : '',
    ], static fn (string $v): bool => $v !== '');

    return '/tasks' . ($params !== [] ? '?' . http_build_query($params) : '');
};
?>
<section class="card" aria-labelledby="tasks-filter-title">
  <div class="card-header">
    <div>
      <h2 id="tasks-filter-title" class="card-title">Filtrer les tâches</h2>
      <p class="card-subtitle"><?= e($totalItems) ?> tâche(s) · pagination par 25 · les retards sont signalés automatiquement.</p>
    </div>
    <?php if ($allowCreate): ?>
      <a href="/tasks/create" class="btn btn-primary">Nouvelle tâche</a>
    <?php endif; ?>
  </div>

  <form method="get" action="/tasks" class="filter-bar">
    <div class="form-group">
      <label for="status">Statut</label>
      <select id="status" name="status">
        <option value="">Tous</option>
        <?php foreach ($sLabels as $code => $label): ?>
          <option value="<?= e($code) ?>"<?= ($activeFilters['status'] ?? '') === $code ? ' selected' : '' ?>>
            <?= e($label) ?>
          </option>
        <?php endforeach; ?>
      </select>
    </div>

    <div class="form-group">
      <label for="priority">Priorité</label>
      <select id="priority" name="priority">
        <option value="">Toutes</option>
        <?php foreach ($pLabels as $code => $label): ?>
          <option value="<?= e($code) ?>"<?= ($activeFilters['priority'] ?? '') === $code ? ' selected' : '' ?>>
            <?= e($label) ?>
          </option>
        <?php endforeach; ?>
      </select>
    </div>

    <div class="form-group">
      <label for="department_id">Département</label>
      <select id="department_id" name="department_id">
        <option value="">Tous</option>
        <?php foreach ($deptOptions as $dept): ?>
          <option
            value="<?= e($dept['department_id']) ?>"
            <?= (int) ($activeFilters['department_id'] ?? 0) === (int) $dept['department_id'] ? ' selected' : '' ?>
          ><?= e($dept['department_name']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>

    <div class="form-group">
      <label for="assigned_to">Responsable</label>
      <select id="assigned_to" name="assigned_to">
        <option value="">Tous</option>
        <?php foreach ($staffList as $st): ?>
          <option
            value="<?= e($st['staff_id']) ?>"
            <?= (int) ($activeFilters['assigned_to'] ?? 0) === (int) $st['staff_id'] ? ' selected' : '' ?>
          ><?= e($st['name']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>

    <div class="form-group">
      <label for="from">Échéance du</label>
      <input type="date" id="from" name="from" value="<?= e($activeFilters['from'] ?? '') ?>">
    </div>

    <div class="form-group">
      <label for="to">Au</label>
      <input type="date" id="to" name="to" value="<?= e($activeFilters['to'] ?? '') ?>">
    </div>

    <div class="form-group" style="display: flex; align-items: center; gap: 0.45rem;">
      <input type="checkbox" id="overdue" name="overdue" value="1"<?= !empty($activeFilters['overdue']) ? ' checked' : '' ?>>
      <label for="overdue" style="margin: 0;">En retard uniquement</label>
    </div>

    <div class="form-actions" style="padding-top: 0;">
      <button type="submit" class="btn btn-navy">Filtrer</button>
      <a href="/tasks" class="btn btn-secondary">Réinitialiser</a>
    </div>
  </form>
</section>

<div class="table-wrapper">
  <table class="data-table">
    <thead>
      <tr>
        <th>Tâche</th>
        <th>Responsable</th>
        <th>Priorité</th>
        <th>Échéance</th>
        <th>Avancement</th>
        <th>Statut</th>
        <th class="text-right">Action</th>
      </tr>
    </thead>
    <tbody>
      <?php if ($listRows === []): ?>
        <tr>
          <td colspan="7">Aucune tâche ne correspond aux critères sélectionnés.</td>
        </tr>
      <?php else: ?>
        <?php foreach ($listRows as $row): ?>
          <?php
          $taskId = (int) $row['task_id'];
          $status = (string) $row['status'];
          $priority = (string) $row['priority'];
          $progress = max(0, min(100, (int) $row['progress']));
          $overdue = \App\Models\Task::isOverdue((string) $row['due_date'], $status, $refToday);
          ?>
          <tr>
            <td>
              <a href="/tasks/show?id=<?= e($taskId) ?>"><strong><?= e($row['title']) ?></strong></a>
              <?php if (!empty($row['department_name'])): ?>
                <br><span class="form-hint"><?= e($row['department_name']) ?></span>
              <?php endif; ?>
            </td>
            <td><?= e($row['assignee_name']) ?></td>
            <td><span class="badge <?= e($priorityBadge($priority)) ?>"><?= e($pLabels[$priority] ?? $priority) ?></span></td>
            <td class="tabular-nums">
              <?= e($row['due_date']) ?>
              <?php if ($overdue): ?>
                <br><span class="badge badge-danger">En retard</span>
              <?php endif; ?>
            </td>
            <td>
              <div class="bar-track" aria-label="Avancement <?= e($progress) ?> pour cent">
                <div class="bar-fill is-teal" style="width: <?= e($progress) ?>%;"></div>
              </div>
              <span class="form-hint tabular-nums"><?= e($progress) ?> %</span>
            </td>
            <td><span class="badge <?= e($statusBadge($status)) ?>"><?= e($sLabels[$status] ?? $status) ?></span></td>
            <td class="text-right">
              <a href="/tasks/show?id=<?= e($taskId) ?>" class="btn btn-secondary btn-sm">Ouvrir</a>
            </td>
          </tr>
        <?php endforeach; ?>
      <?php endif; ?>
    </tbody>
  </table>
</div>

<?php if ($totalPages > 1): ?>
  <nav class="pagination" aria-label="Pagination des tâches">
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
