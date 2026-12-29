<?php

declare(strict_types=1);

/**
 * Formulaire de création / modification d'une matière (EF-23).
 * Aucun JavaScript ; validation serveur stricte + jeton CSRF.
 */
$current = is_array($subject ?? null) ? $subject : null;
$deptOptions = is_array($departments ?? null) ? $departments : [];
$isEdit = $current !== null;
$actionUrl = $isEdit ? '/subjects/edit' : '/subjects/create';
$selectedDeptId = (int) ($current['department_id'] ?? 0);
?>
<section class="card" aria-labelledby="subject-form-title">
  <div class="card-header">
    <div>
      <h2 id="subject-form-title" class="card-title">
        <?= $isEdit ? 'Modifier la matière' : 'Créer une matière' ?>
      </h2>
      <p class="card-subtitle">Le nom doit être unique au sein du département choisi.</p>
    </div>
    <a href="/subjects" class="btn btn-secondary">Retour à la liste</a>
  </div>

  <form method="post" action="<?= e($actionUrl) ?>" class="form-grid">
    <input type="hidden" name="csrf_token" value="<?= e($csrfToken ?? '') ?>">
    <?php if ($isEdit): ?>
      <input type="hidden" name="subject_id" value="<?= e($current['subject_id']) ?>">
    <?php endif; ?>

    <div class="form-group">
      <label for="subject_name">Nom de la matière *</label>
      <input
        type="text"
        id="subject_name"
        name="subject_name"
        value="<?= e($current['subject_name'] ?? '') ?>"
        minlength="2"
        maxlength="150"
        placeholder="Ex. Bases de données MySQL"
        required
      >
    </div>

    <div class="form-group">
      <label for="department_id">Département *</label>
      <select id="department_id" name="department_id" required>
        <option value="">Sélectionner un département…</option>
        <?php foreach ($deptOptions as $dept): ?>
          <option
            value="<?= e($dept['department_id']) ?>"
            <?= $selectedDeptId === (int) $dept['department_id'] ? ' selected' : '' ?>
          ><?= e($dept['department_name']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>

    <div class="form-actions">
      <button type="submit" class="btn btn-primary">
        <?= $isEdit ? 'Enregistrer les modifications' : 'Créer la matière' ?>
      </button>
      <a href="/subjects" class="btn btn-secondary">Annuler</a>
    </div>
  </form>
</section>
