<?php

declare(strict_types=1);

/**
 * Liste des départements (EF-08).
 * Actions de création, modification et suppression visibles uniquement pour l'ADMIN.
 */
$listRows = is_array($rows ?? null) ? $rows : [];
$isManager = !empty($canManage);
$query = (string) ($search ?? '');
?>
<section class="card" aria-labelledby="departments-title">
  <div class="card-header">
    <div>
      <h2 id="departments-title" class="card-title">Départements de l’établissement</h2>
      <p class="card-subtitle"><?= e(count($listRows)) ?> département(s) · la suppression est refusée s’il est utilisé.</p>
    </div>
    <?php if ($isManager): ?>
      <a href="/departments/create" class="btn btn-primary">Nouveau département</a>
    <?php endif; ?>
  </div>

  <form method="get" action="/departments" class="filter-bar">
    <div class="form-group">
      <label for="q">Rechercher un département</label>
      <input type="search" id="q" name="q" value="<?= e($query) ?>" placeholder="Nom du département…">
    </div>
    <div class="form-actions" style="padding-top: 0;">
      <button type="submit" class="btn btn-navy">Filtrer</button>
      <?php if ($query !== ''): ?>
        <a href="/departments" class="btn btn-secondary">Réinitialiser</a>
      <?php endif; ?>
    </div>
  </form>
</section>

<div class="table-wrapper">
  <table class="data-table">
    <thead>
      <tr>
        <th>Nom du département</th>
        <th class="text-right">Personnel actif</th>
        <th class="text-right">Total dossiers</th>
        <th class="text-right">Matières</th>
        <?php if ($isManager): ?>
          <th class="text-right">Actions</th>
        <?php endif; ?>
      </tr>
    </thead>
    <tbody>
      <?php if ($listRows === []): ?>
        <tr>
          <td colspan="<?= $isManager ? 5 : 4 ?>">Aucun département trouvé.</td>
        </tr>
      <?php else: ?>
        <?php foreach ($listRows as $row): ?>
          <?php
          $deptId = (int) $row['department_id'];
          $staffCount = (int) $row['staff_count'];
          $activeCount = (int) $row['active_staff_count'];
          $subjectCount = (int) $row['subject_count'];
          $isUsed = ($staffCount + $subjectCount) > 0;
          ?>
          <tr>
            <td><strong><?= e($row['department_name']) ?></strong></td>
            <td class="text-right tabular-nums"><?= e($activeCount) ?></td>
            <td class="text-right tabular-nums"><?= e($staffCount) ?></td>
            <td class="text-right tabular-nums"><?= e($subjectCount) ?></td>
            <?php if ($isManager): ?>
              <td class="text-right">
                <div style="display: inline-flex; flex-wrap: wrap; gap: 0.35rem; justify-content: flex-end;">
                  <a href="/departments/edit?id=<?= e($deptId) ?>" class="btn btn-secondary btn-sm">Modifier</a>
                  <form method="post" action="/departments/delete" style="display: inline;">
                    <input type="hidden" name="csrf_token" value="<?= e($csrfToken ?? '') ?>">
                    <input type="hidden" name="department_id" value="<?= e($deptId) ?>">
                    <button
                      type="submit"
                      class="btn <?= $isUsed ? 'btn-secondary' : 'btn-danger' ?> btn-sm"
                      <?= $isUsed ? 'title="Département utilisé : suppression refusée par le serveur"' : '' ?>
                    >Supprimer</button>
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
