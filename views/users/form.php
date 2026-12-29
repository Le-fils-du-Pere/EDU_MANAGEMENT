<?php

declare(strict_types=1);

/**
 * Formulaire de création / modification d'un compte utilisateur (ADMIN uniquement).
 */
$acct = is_array($account ?? null) ? $account : null;
$isEdit = $acct !== null;
$options = is_array($staffOptions ?? null) ? $staffOptions : [];
$action = $isEdit ? '/users/edit' : '/users/create';
$selectedRole = (string) ($acct['role'] ?? 'PEDAGOGIQUE');
$selectedStatus = (string) ($acct['status'] ?? 'actif');
$selectedStaffId = (int) ($acct['staff_id'] ?? 0);
?>
<section class="card" aria-labelledby="user-form-title" style="max-width: 720px;">
  <div class="card-header">
    <div>
      <h2 id="user-form-title" class="card-title">
        <?= $isEdit ? 'Modifier le compte' : 'Créer un compte utilisateur' ?>
      </h2>
      <p class="card-subtitle">
        <?= $isEdit
            ? 'Mettez à jour le rôle, la liaison au dossier personnel ou le statut.'
            : 'Le changement de mot de passe sera automatiquement exigé à la première connexion.' ?>
      </p>
    </div>
  </div>

  <form method="post" action="<?= e($action) ?>" class="form-grid cols-2">
    <input type="hidden" name="csrf_token" value="<?= e($csrfToken ?? '') ?>">
    <?php if ($isEdit): ?>
      <input type="hidden" name="user_id" value="<?= e($acct['user_id']) ?>">
    <?php endif; ?>

    <div class="form-group">
      <label for="username">Nom d’utilisateur</label>
      <input
        type="text"
        id="username"
        name="username"
        minlength="3"
        maxlength="80"
        value="<?= e($acct['username'] ?? '') ?>"
        required
      >
      <span class="form-hint">Lettres, chiffres, points, tirets ou tirets bas.</span>
    </div>

    <div class="form-group">
      <label for="email">Adresse e-mail</label>
      <input
        type="email"
        id="email"
        name="email"
        maxlength="190"
        value="<?= e($acct['email'] ?? '') ?>"
        required
      >
    </div>

    <div class="form-group">
      <label for="role">Rôle principal</label>
      <select id="role" name="role" required>
        <option value="ADMIN"<?= $selectedRole === 'ADMIN' ? ' selected' : '' ?>>Administrateur</option>
        <option value="ADMINISTRATIF"<?= $selectedRole === 'ADMINISTRATIF' ? ' selected' : '' ?>>Personnel administratif</option>
        <option value="PEDAGOGIQUE"<?= $selectedRole === 'PEDAGOGIQUE' ? ' selected' : '' ?>>Personnel pédagogique</option>
      </select>
    </div>

    <div class="form-group">
      <label for="status">Statut du compte</label>
      <select id="status" name="status" required>
        <option value="actif"<?= $selectedStatus === 'actif' ? ' selected' : '' ?>>Actif</option>
        <option value="inactif"<?= $selectedStatus === 'inactif' ? ' selected' : '' ?>>Inactif</option>
      </select>
    </div>

    <div class="form-group">
      <label for="staff_id">Dossier du personnel lié (facultatif)</label>
      <select id="staff_id" name="staff_id">
        <option value="">Aucun dossier lié</option>
        <?php foreach ($options as $staff): ?>
          <option value="<?= e($staff['staff_id']) ?>"<?= (int) $staff['staff_id'] === $selectedStaffId ? ' selected' : '' ?>>
            <?= e($staff['name']) ?> (<?= e($staff['email']) ?>)
          </option>
        <?php endforeach; ?>
      </select>
    </div>

    <div class="form-group" style="justify-content: center;">
      <label style="display: inline-flex; align-items: center; gap: 0.5rem; font-weight: 500;">
        <input
          type="checkbox"
          name="is_coordinator"
          value="1"
          <?= !empty($acct['is_coordinator']) ? 'checked' : '' ?>
          style="width: auto; min-height: auto;"
        >
        Coordinateur pédagogique (applicable au rôle Pédagogique)
      </label>
    </div>

    <?php if (!$isEdit): ?>
      <div class="form-group" style="grid-column: 1 / -1;">
        <label for="password">Mot de passe temporaire</label>
        <input type="password" id="password" name="password" minlength="10" autocomplete="new-password" required>
        <span class="form-hint">10 à 72 caractères, sans mot courant ni nom d’utilisateur. Valable 72 heures ; à transmettre par un canal sûr.</span>
      </div>
    <?php endif; ?>

    <div class="form-actions" style="grid-column: 1 / -1;">
      <button type="submit" class="btn btn-primary"><?= $isEdit ? 'Enregistrer' : 'Créer le compte' ?></button>
      <a href="/users" class="btn btn-secondary">Annuler</a>
    </div>
  </form>
</section>
