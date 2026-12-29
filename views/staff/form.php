<?php

declare(strict_types=1);

/**
 * Formulaire création / modification d'un dossier du personnel (EF-09, EF-11).
 */
$rec = is_array($record ?? null) ? $record : null;
$isEdit = $rec !== null;
$deptOptions = is_array($departments ?? null) ? $departments : [];
$userOptions = is_array($availableUsers ?? null) ? $availableUsers : [];
$showUserLink = !empty($canLinkUser);
$action = $isEdit ? '/staff/edit' : '/staff/create';
$selectedDeptId = (int) ($rec['department_id'] ?? 0);
$selectedStatus = (string) ($rec['status'] ?? 'actif');
$selectedUserId = (int) ($rec['linked_user_id'] ?? 0);
?>
<section class="card" aria-labelledby="staff-form-title" style="max-width: 760px;">
  <div class="card-header">
    <div>
      <h2 id="staff-form-title" class="card-title">
        <?= $isEdit ? 'Modifier le dossier du personnel' : 'Nouveau dossier du personnel' ?>
      </h2>
      <p class="card-subtitle">L’adresse e-mail doit être unique. Le statut « Archivé » conserve l’historique et désactive le compte lié.</p>
    </div>
  </div>

  <form method="post" action="<?= e($action) ?>" class="form-grid cols-2">
    <input type="hidden" name="csrf_token" value="<?= e($csrfToken ?? '') ?>">
    <?php if ($isEdit): ?>
      <input type="hidden" name="staff_id" value="<?= e($rec['staff_id']) ?>">
    <?php endif; ?>

    <div class="form-group">
      <label for="name">Nom complet *</label>
      <input type="text" id="name" name="name" minlength="2" maxlength="150" value="<?= e($rec['name'] ?? '') ?>" required>
    </div>

    <div class="form-group">
      <label for="email">Adresse e-mail *</label>
      <input type="email" id="email" name="email" maxlength="190" value="<?= e($rec['email'] ?? '') ?>" required>
      <span class="form-hint">Doit être unique dans le système (EF-09).</span>
    </div>

    <div class="form-group">
      <label for="position">Fonction *</label>
      <input type="text" id="position" name="position" minlength="2" maxlength="120" value="<?= e($rec['position'] ?? '') ?>" required>
    </div>

    <div class="form-group">
      <label for="department_id">Département *</label>
      <select id="department_id" name="department_id" required>
        <option value="">Sélectionner un département</option>
        <?php foreach ($deptOptions as $dept): ?>
          <option
            value="<?= e($dept['department_id']) ?>"
            <?= (int) $dept['department_id'] === $selectedDeptId ? ' selected' : '' ?>
          ><?= e($dept['department_name']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>

    <div class="form-group">
      <label for="phone">Téléphone</label>
      <input type="tel" id="phone" name="phone" maxlength="40" value="<?= e($rec['phone'] ?? '') ?>">
    </div>

    <div class="form-group">
      <label for="status">Statut</label>
      <select id="status" name="status" required>
        <option value="actif"<?= $selectedStatus === 'actif' ? ' selected' : '' ?>>Actif</option>
        <option value="inactif"<?= $selectedStatus === 'inactif' ? ' selected' : '' ?>>Archivé (inactif)</option>
      </select>
    </div>

    <div class="form-group" style="grid-column: 1 / -1;">
      <label for="address">Adresse</label>
      <input type="text" id="address" name="address" maxlength="255" value="<?= e($rec['address'] ?? '') ?>">
    </div>

    <?php if ($showUserLink): ?>
      <div class="form-group" style="grid-column: 1 / -1;">
        <label for="user_id">Compte de connexion lié (facultatif — ADMIN)</label>
        <select id="user_id" name="user_id">
          <option value="">Aucun compte lié</option>
          <?php foreach ($userOptions as $opt): ?>
            <option
              value="<?= e($opt['user_id']) ?>"
              <?= (int) $opt['user_id'] === $selectedUserId ? ' selected' : '' ?>
            ><?= e($opt['username']) ?> — <?= e($opt['email']) ?> (<?= e($opt['role']) ?>)</option>
          <?php endforeach; ?>
        </select>
      </div>
    <?php endif; ?>

    <div class="form-actions" style="grid-column: 1 / -1;">
      <button type="submit" class="btn btn-primary"><?= $isEdit ? 'Enregistrer' : 'Créer le dossier' ?></button>
      <a href="/staff" class="btn btn-secondary">Annuler</a>
    </div>
  </form>
</section>
