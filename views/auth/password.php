<?php

declare(strict_types=1);

/**
 * Changement de mot de passe forcé à la première connexion (EF-05) ou volontaire (EF-07).
 */
$isForced = !empty($forced);
?>
<section class="card" aria-labelledby="password-title" style="max-width: 560px;">
  <div class="card-header">
    <div>
      <h2 id="password-title" class="card-title">
        <?= $isForced ? 'Définir votre nouveau mot de passe' : 'Modifier mon mot de passe' ?>
      </h2>
      <p class="card-subtitle">
        <?= $isForced
            ? 'Obligatoire avant d’accéder aux autres modules de l’application (EF-05).'
            : '10 à 72 caractères, sans mot courant ni nom d’utilisateur.' ?>
      </p>
    </div>
    <?php if ($isForced): ?>
      <span class="badge badge-warning">Action requise</span>
    <?php endif; ?>
  </div>

  <form method="post" action="/password" class="form-grid">
    <input type="hidden" name="csrf_token" value="<?= e($csrfToken ?? '') ?>">

    <div class="form-group">
      <label for="current_password">Mot de passe actuel</label>
      <input type="password" id="current_password" name="current_password" autocomplete="current-password" required>
    </div>

    <div class="form-group">
      <label for="new_password">Nouveau mot de passe</label>
      <input
        type="password"
        id="new_password"
        name="new_password"
        minlength="10"
        autocomplete="new-password"
        required
      >
      <span class="form-hint">10 à 72 caractères, sans mot courant ni nom d’utilisateur.</span>
    </div>

    <div class="form-group">
      <label for="confirm_password">Confirmer le nouveau mot de passe</label>
      <input
        type="password"
        id="confirm_password"
        name="confirm_password"
        minlength="10"
        autocomplete="new-password"
        required
      >
    </div>

    <div class="form-actions">
      <button type="submit" class="btn btn-primary">Enregistrer le mot de passe</button>
      <?php if (!$isForced): ?>
        <a href="/profile" class="btn btn-secondary">Retour au profil</a>
      <?php endif; ?>
    </div>
  </form>
</section>
