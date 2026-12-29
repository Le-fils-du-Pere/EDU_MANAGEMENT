<?php

declare(strict_types=1);

use App\Core\Csrf;

/**
 * Formulaire de création / édition d'un plan de cours (EF-27, zéro JS).
 */
$existing = is_array($plan ?? null) ? $plan : null;
$isEdit = $existing !== null;
$subjects = is_array($subjects ?? null) ? $subjects : [];
$defaultDate = (string) ($existing['date'] ?? ($today ?? date('Y-m-d')));
$actionUrl = $isEdit ? '/lesson-plans/edit' : '/lesson-plans/create';
?>
<section class="card" aria-labelledby="lp-form-title">
  <div class="card-header">
    <div>
      <h2 id="lp-form-title" class="card-title">
        <?= $isEdit ? 'Modifier le plan de cours' : 'Nouveau plan de cours' ?>
      </h2>
      <p class="card-subtitle">
        Enregistrez un brouillon ou soumettez directement le plan pour validation pédagogique.
      </p>
    </div>
    <a href="<?= $isEdit ? '/lesson-plans/show?id=' . e($existing['plan_id']) : '/lesson-plans' ?>" class="btn btn-secondary">
      Retour
    </a>
  </div>

  <?php if ($isEdit && !empty($existing['review_comment'])): ?>
    <div class="alert alert-warning" role="alert">
      <strong>Commentaire de renvoi :</strong> <?= e($existing['review_comment']) ?>
    </div>
  <?php endif; ?>

  <form method="post" action="<?= e($actionUrl) ?>" class="form-grid">
    <?= Csrf::field() ?>
    <?php if ($isEdit): ?>
      <input type="hidden" name="plan_id" value="<?= e($existing['plan_id']) ?>">
    <?php endif; ?>

    <div class="form-group">
      <label for="subject_id">Matière *</label>
      <select id="subject_id" name="subject_id" required>
        <option value="">Sélectionner une matière</option>
        <?php foreach ($subjects as $sub): ?>
          <option
            value="<?= e($sub['subject_id']) ?>"
            <?= (int) ($existing['subject_id'] ?? 0) === (int) $sub['subject_id'] ? ' selected' : '' ?>
          >
            <?= e($sub['subject_name']) ?>
          </option>
        <?php endforeach; ?>
      </select>
    </div>

    <div class="form-group">
      <label for="date">Date de la séance *</label>
      <input
        type="date"
        id="date"
        name="date"
        value="<?= e($defaultDate) ?>"
        required
      >
    </div>

    <div class="form-group form-group-full">
      <label for="topic">Thème du cours *</label>
      <input
        type="text"
        id="topic"
        name="topic"
        maxlength="200"
        value="<?= e($existing['topic'] ?? '') ?>"
        placeholder="Ex. Modélisation relationnelle et clés étrangères"
        required
      >
    </div>

    <div class="form-group form-group-full">
      <label for="content">Contenu pédagogique et objectifs *</label>
      <textarea
        id="content"
        name="content"
        rows="7"
        maxlength="15000"
        placeholder="Décrivez les objectifs, le plan de séance, les exercices prévus et l’évaluation..."
        required
      ><?= e($existing['content'] ?? '') ?></textarea>
    </div>

    <div class="form-actions form-group-full">
      <button type="submit" name="intent" value="<?= $isEdit ? 'save' : 'draft' ?>" class="btn btn-secondary">
        <?= $isEdit ? 'Enregistrer les modifications' : 'Enregistrer en brouillon' ?>
      </button>
      <button type="submit" name="intent" value="submit" class="btn btn-primary">
        Enregistrer et soumettre
      </button>
    </div>
  </form>
</section>
