<?php

declare(strict_types=1);

/**
 * Catalogue des matières par département (EF-23).
 * Actions de gestion visibles uniquement pour ADMIN et COORDINATEUR.
 */
$listRows = is_array($rows ?? null) ? $rows : [];
$deptOptions = is_array($departments ?? null) ? $departments : [];
$selectedDept = (int) ($departmentId ?? 0);
$query = (string) ($search ?? '');
$isManager = !empty($canManage);
?>
<section class="card" aria-labelledby="subjects-title">
  <div class="card-header">
    <div>
      <h2 id="subjects-title" class="card-title">Catalogue des matières</h2>
      <p class="card-subtitle">
        <?= e(count($listRows)) ?> matière(s) · aucun doublon autorisé au sein d’un même département.
      </p>
    </div>
    <?php if ($isManager): ?>
      <a href="/subjects/create" class="btn btn-primary">Nouvelle matière</a>
    <?php endif; ?>
  </div>

  <form method="get" action="/subjects" class="filter-bar">
    <div class="form-group">
      <label for="department_id">Département</label>
      <select id="department_id" name="department_id">
        <option value="">Tous les départements</option>
        <?php foreach ($deptOptions as $dept): ?>
          <option
            value="<?= e($dept['department_id']) ?>"
            <?= $selectedDept === (int) $dept['department_id'] ? ' selected' : '' ?>
          ><?= e($dept['department_name']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>

    <div class="form-group">
      <label for="q">Rechercher</label>
      <input type="search" id="q" name="q" value="<?= e($query) ?>" placeholder="Nom de la matière…">
    </div>

    <div class="form-actions" style="padding-top: 0;">
      <button type="submit" class="btn btn-navy">Filtrer</button>
      <?php if ($selectedDept > 0 || $query !== ''): ?>
        <a href="/subjects" class="btn btn-secondary">Réinitialiser</a>
      <?php endif; ?>
    </div>
  </form>
</section>

<div class="table-wrapper">
  <table class="data-table">
    <thead>
      <tr>
        <th>Matière</th>
        <th>Département</th>
        <th class="text-right">Affectations</th>
        <th class="text-right">Créneaux</th>
        <th class="text-right">Plans de cours</th>
        <?php if ($isManager): ?>
          <th class="text-right">Actions</th>
        <?php endif; ?>
      </tr>
    </thead>
    <tbody>
      <?php if ($listRows === []): ?>
        <tr>
          <td colspan="<?= $isManager ? 6 : 5 ?>">Aucune matière trouvée.</td>
        </tr>
      <?php else: ?>
        <?php foreach ($listRows as $row): ?>
          <?php
          $subjectId = (int) $row['subject_id'];
          $assignmentCount = (int) $row['assignment_count'];
          $timetableCount = (int) $row['timetable_count'];
          $planCount = (int) $row['plan_count'];
          $isUsed = ($assignmentCount + $timetableCount + $planCount) > 0;
          ?>
          <tr>
            <td><strong><?= e($row['subject_name']) ?></strong></td>
            <td><?= e($row['department_name']) ?></td>
            <td class="text-right tabular-nums"><?= e($assignmentCount) ?></td>
            <td class="text-right tabular-nums"><?= e($timetableCount) ?></td>
            <td class="text-right tabular-nums"><?= e($planCount) ?></td>
            <?php if ($isManager): ?>
              <td class="text-right">
                <div style="display: inline-flex; flex-wrap: wrap; gap: 0.35rem; justify-content: flex-end;">
                  <a href="/subjects/edit?id=<?= e($subjectId) ?>" class="btn btn-secondary btn-sm">Modifier</a>
                  <form method="post" action="/subjects/delete" style="display: inline;">
                    <input type="hidden" name="csrf_token" value="<?= e($csrfToken ?? '') ?>">
                    <input type="hidden" name="subject_id" value="<?= e($subjectId) ?>">
                    <button
                      type="submit"
                      class="btn <?= $isUsed ? 'btn-secondary' : 'btn-danger' ?> btn-sm"
                      <?= $isUsed ? 'title="Matière utilisée : suppression refusée par le serveur"' : '' ?>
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
