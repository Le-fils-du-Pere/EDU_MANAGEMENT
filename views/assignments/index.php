<?php

declare(strict_types=1);

/**
 * Liste filtrable et paginée (25 par page) des affectations d'enseignement (EF-24).
 * Actions de création et suppression réservées à ADMIN et COORDINATEUR.
 */
$listRows = is_array($rows ?? null) ? $rows : [];
$activeFilters = is_array($filters ?? null) ? $filters : [];
$deptOptions = is_array($departments ?? null) ? $departments : [];
$subjectOptions = is_array($subjects ?? null) ? $subjects : [];
$staffList = is_array($staffOptions ?? null) ? $staffOptions : [];
$isManager = !empty($canManage);
$currentPage = (int) ($page ?? 1);
$totalPages = (int) ($pages ?? 1);
$totalItems = (int) ($total ?? 0);

$queryBase = static function (int $targetPage) use ($activeFilters): string {
    $params = array_filter([
        'department_id' => !empty($activeFilters['department_id']) ? (string) $activeFilters['department_id'] : '',
        'subject_id' => !empty($activeFilters['subject_id']) ? (string) $activeFilters['subject_id'] : '',
        'staff_id' => !empty($activeFilters['staff_id']) ? (string) $activeFilters['staff_id'] : '',
        'class_label' => (string) ($activeFilters['class_label'] ?? ''),
        'page' => $targetPage > 1 ? (string) $targetPage : '',
    ], static fn (string $v): bool => $v !== '');

    return '/assignments' . ($params !== [] ? '?' . http_build_query($params) : '');
};
?>
<section class="card" aria-labelledby="assignments-title">
  <div class="card-header">
    <div>
      <h2 id="assignments-title" class="card-title">Affectations d’enseignement</h2>
      <p class="card-subtitle">
        <?= e($totalItems) ?> affectation(s) · pagination par 25 · aucun doublon enseignant / matière / classe.
      </p>
    </div>
    <?php if ($isManager): ?>
      <a href="/assignments/create" class="btn btn-primary">Nouvelle affectation</a>
    <?php endif; ?>
  </div>

  <form method="get" action="/assignments" class="filter-bar">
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
      <label for="subject_id">Matière</label>
      <select id="subject_id" name="subject_id">
        <option value="">Toutes</option>
        <?php foreach ($subjectOptions as $sub): ?>
          <option
            value="<?= e($sub['subject_id']) ?>"
            <?= (int) ($activeFilters['subject_id'] ?? 0) === (int) $sub['subject_id'] ? ' selected' : '' ?>
          ><?= e($sub['subject_name']) ?> (<?= e($sub['department_name']) ?>)</option>
        <?php endforeach; ?>
      </select>
    </div>

    <div class="form-group">
      <label for="staff_id">Enseignant</label>
      <select id="staff_id" name="staff_id">
        <option value="">Tous</option>
        <?php foreach ($staffList as $st): ?>
          <option
            value="<?= e($st['staff_id']) ?>"
            <?= (int) ($activeFilters['staff_id'] ?? 0) === (int) $st['staff_id'] ? ' selected' : '' ?>
          ><?= e($st['name']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>

    <div class="form-group">
      <label for="class_label">Classe</label>
      <input
        type="search"
        id="class_label"
        name="class_label"
        value="<?= e($activeFilters['class_label'] ?? '') ?>"
        placeholder="Ex. DEV-1A"
      >
    </div>

    <div class="form-actions" style="padding-top: 0;">
      <button type="submit" class="btn btn-navy">Filtrer</button>
      <a href="/assignments" class="btn btn-secondary">Réinitialiser</a>
    </div>
  </form>
</section>

<div class="table-wrapper">
  <table class="data-table">
    <thead>
      <tr>
        <th>Enseignant</th>
        <th>Matière</th>
        <th>Département</th>
        <th>Classe</th>
        <th class="text-right">Créneaux</th>
        <?php if ($isManager): ?>
          <th class="text-right">Action</th>
        <?php endif; ?>
      </tr>
    </thead>
    <tbody>
      <?php if ($listRows === []): ?>
        <tr>
          <td colspan="<?= $isManager ? 6 : 5 ?>">Aucune affectation trouvée.</td>
        </tr>
      <?php else: ?>
        <?php foreach ($listRows as $row): ?>
          <?php
          $assignmentId = (int) $row['assignment_id'];
          $slotCount = (int) $row['timetable_count'];
          $isUsed = $slotCount > 0;
          ?>
          <tr>
            <td>
              <strong><?= e($row['staff_name']) ?></strong>
              <?php if ((string) $row['staff_status'] !== 'actif'): ?>
                <br><span class="badge badge-muted">Archivé</span>
              <?php endif; ?>
            </td>
            <td><?= e($row['subject_name']) ?></td>
            <td><?= e($row['department_name']) ?></td>
            <td><span class="badge badge-info"><?= e($row['class_label']) ?></span></td>
            <td class="text-right tabular-nums"><?= e($slotCount) ?></td>
            <?php if ($isManager): ?>
              <td class="text-right">
                <form method="post" action="/assignments/delete" style="display: inline;">
                  <input type="hidden" name="csrf_token" value="<?= e($csrfToken ?? '') ?>">
                  <input type="hidden" name="assignment_id" value="<?= e($assignmentId) ?>">
                  <button
                    type="submit"
                    class="btn <?= $isUsed ? 'btn-secondary' : 'btn-danger' ?> btn-sm"
                    <?= $isUsed ? 'title="Affectation utilisée par un emploi du temps : suppression refusée"' : '' ?>
                  >Retirer</button>
                </form>
              </td>
            <?php endif; ?>
          </tr>
        <?php endforeach; ?>
      <?php endif; ?>
    </tbody>
  </table>
</div>

<?php if ($totalPages > 1): ?>
  <nav class="pagination" aria-label="Pagination des affectations">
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
