<?php

declare(strict_types=1);

/**
 * Formulaire création / modification d'un département (ADMIN uniquement, EF-08).
 */
$dept = is_array($department ?? null) ? $department : null;
$isEdit = $dept !== null;
$action = $isEdit ? '/departments/edit' : '/departments/create';
?>
<section class="card" aria-labelledby="department-form-title" style="max-width: 560px;">
  <div class="card-header">
    <div>
      <h2 id="department-form-title" class="card-title">
        <?= $isEdit ? 'Modifier le département' : 'Créer un département' ?>
      </h2>
      <p class="card-subtitle">Le nom doit être unique dans l’établissement (EF-08).</p>
    </div>
  </div>

  <form method="post" action="<?= e($action) ?>" class="form-grid">
    <input type="hidden" name="csrf_token" value="<?= e($csrfToken ?? '') ?>">
    <?php if ($isEdit): ?>
      <input type="hidden" name="department_id" value="<?= e($dept['department_id']) ?>">
    <?php endif; ?>

    <div class="form-group">
      <label for="department_name">Nom du département</label>
      <input
        type="text"
        id="department_name"
        name="department_name"
        minlength="2"
        maxlength="120"
        value="<?= e($dept['department_name'] ?? '') ?>"
        required
      >
      <span class="form-hint">Entre 2 et 120 caractères.</span>
    </div>

    <div class="form-actions">
      <button type="submit" class="btn btn-primary"><?= $isEdit ? 'Enregistrer' : 'Créer le département' ?></button>
      <a href="/departments" class="btn btn-secondary">Annuler</a>
    </div>
  </form>
</section>
