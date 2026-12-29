<?php

declare(strict_types=1);

/**
 * Formulaire de création d'une affectation d'enseignement (EF-24).
 * Aucun JavaScript ; seul le personnel actif est proposé.
 */
$staffList = is_array($staffOptions ?? null) ? $staffOptions : [];
$subjectOptions = is_array($subjects ?? null) ? $subjects : [];
$existingClasses = is_array($classes ?? null) ? $classes : [];
?>
<section class="card" aria-labelledby="assignment-form-title">
  <div class="card-header">
    <div>
      <h2 id="assignment-form-title" class="card-title">Affecter un enseignant</h2>
      <p class="card-subtitle">
        Chaque combinaison enseignant / matière / classe est unique (aucun doublon accepté).
      </p>
    </div>
    <a href="/assignments" class="btn btn-secondary">Retour à la liste</a>
  </div>

  <form method="post" action="/assignments/create" class="form-grid">
    <input type="hidden" name="csrf_token" value="<?= e($csrfToken ?? '') ?>">

    <div class="form-group">
      <label for="staff_id">Enseignant (dossier actif) *</label>
      <select id="staff_id" name="staff_id" required>
        <option value="">Sélectionner un enseignant…</option>
        <?php foreach ($staffList as $st): ?>
          <option value="<?= e($st['staff_id']) ?>">
            <?= e($st['name']) ?> — <?= e($st['position']) ?> (<?= e($st['department_name']) ?>)
          </option>
        <?php endforeach; ?>
      </select>
    </div>

    <div class="form-group">
      <label for="subject_id">Matière *</label>
      <select id="subject_id" name="subject_id" required>
        <option value="">Sélectionner une matière…</option>
        <?php foreach ($subjectOptions as $sub): ?>
          <option value="<?= e($sub['subject_id']) ?>">
            <?= e($sub['subject_name']) ?> — <?= e($sub['department_name']) ?>
          </option>
        <?php endforeach; ?>
      </select>
    </div>

    <div class="form-group">
      <label for="class_label">Classe / promotion *</label>
      <input
        type="text"
        id="class_label"
        name="class_label"
        list="known-classes"
        minlength="2"
        maxlength="80"
        placeholder="Ex. DEV-1A, RES-2A, COMPTA-1B"
        required
      >
      <?php if ($existingClasses !== []): ?>
        <datalist id="known-classes">
          <?php foreach ($existingClasses as $className): ?>
            <option value="<?= e($className) ?>"></option>
          <?php endforeach; ?>
        </datalist>
      <?php endif; ?>
      <span class="form-hint">Saisissez une classe existante ou nouvelle (2 à 80 caractères).</span>
    </div>

    <div class="form-actions">
      <button type="submit" class="btn btn-primary">Enregistrer l’affectation</button>
      <a href="/assignments" class="btn btn-secondary">Annuler</a>
    </div>
  </form>
</section>
