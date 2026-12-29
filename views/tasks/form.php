<?php

declare(strict_types=1);

/**
 * Formulaire de création et d'attribution d'une tâche (EF-17).
 */
$deptOptions = is_array($departments ?? null) ? $departments : [];
$staffList = is_array($staffOptions ?? null) ? $staffOptions : [];
$pLabels = is_array($priorityLabels ?? null) ? $priorityLabels : [];
?>
<section class="card" aria-labelledby="task-form-title">
  <div class="card-header">
    <div>
      <h2 id="task-form-title" class="card-title">Créer et attribuer une tâche</h2>
      <p class="card-subtitle">Titre, responsable et échéance sont obligatoires. Le responsable est notifié automatiquement.</p>
    </div>
    <a href="/tasks" class="btn btn-secondary">Retour à la liste</a>
  </div>

  <form method="post" action="/tasks/create" class="form-grid">
    <input type="hidden" name="csrf_token" value="<?= e($csrfToken ?? '') ?>">

    <div class="form-group form-group-full">
      <label for="title">Titre de la tâche *</label>
      <input type="text" id="title" name="title" minlength="3" maxlength="180" required placeholder="Ex. Préparer les dossiers de rentrée">
    </div>

    <div class="form-group">
      <label for="assigned_to">Responsable *</label>
      <select id="assigned_to" name="assigned_to" required>
        <option value="">Sélectionner un membre du personnel</option>
        <?php foreach ($staffList as $st): ?>
          <option value="<?= e($st['staff_id']) ?>">
            <?= e($st['name']) ?> (<?= e($st['department_name']) ?>)
          </option>
        <?php endforeach; ?>
      </select>
    </div>

    <div class="form-group">
      <label for="department_id">Département (facultatif)</label>
      <select id="department_id" name="department_id">
        <option value="">Aucun département spécifique</option>
        <?php foreach ($deptOptions as $dept): ?>
          <option value="<?= e($dept['department_id']) ?>"><?= e($dept['department_name']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>

    <div class="form-group">
      <label for="priority">Priorité *</label>
      <select id="priority" name="priority" required>
        <?php foreach ($pLabels as $code => $label): ?>
          <option value="<?= e($code) ?>"<?= $code === 'normale' ? ' selected' : '' ?>><?= e($label) ?></option>
        <?php endforeach; ?>
      </select>
    </div>

    <div class="form-group">
      <label for="due_date">Date d’échéance *</label>
      <input type="date" id="due_date" name="due_date" required>
    </div>

    <div class="form-group form-group-full">
      <label for="description">Description et consignes</label>
      <textarea id="description" name="description" rows="4" maxlength="5000" placeholder="Précisez les livrables attendus…"></textarea>
    </div>

    <div class="form-actions form-group-full">
      <button type="submit" class="btn btn-primary">Créer la tâche</button>
      <a href="/tasks" class="btn btn-secondary">Annuler</a>
    </div>
  </form>
</section>
