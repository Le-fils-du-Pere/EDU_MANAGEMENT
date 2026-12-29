<?php

declare(strict_types=1);

/**
 * Réinitialisation du mot de passe par l'administrateur (EF-06).
 */
$acct = is_array($account ?? null) ? $account : [];
?>
<section class="card" aria-labelledby="reset-pwd-title" style="max-width: 560px;">
  <div class="card-header">
    <div>
      <h2 id="reset-pwd-title" class="card-title">Réinitialiser le mot de passe</h2>
      <p class="card-subtitle">Compte ciblé : <strong><?= e($acct['username'] ?? '') ?></strong> (<?= e($acct['email'] ?? '') ?>)</p>
    </div>
    <span class="badge badge-warning">EF-06</span>
  </div>

  <p class="form-hint" style="margin-bottom: 1rem;">
    Cette action débloque également le compte s’il était verrouillé et force le changement du mot de passe à la prochaine connexion.
  </p>

  <form method="post" action="/users/reset-password" class="form-grid">
    <input type="hidden" name="csrf_token" value="<?= e($csrfToken ?? '') ?>">
    <input type="hidden" name="user_id" value="<?= e($acct['user_id'] ?? 0) ?>">

    <div class="form-group">
      <label for="temporary_password">Nouveau mot de passe temporaire</label>
      <input
        type="password"
        id="temporary_password"
        name="temporary_password"
        minlength="10"
        autocomplete="new-password"
        required
      >
      <span class="form-hint">10 à 72 caractères, sans mot courant ni nom d’utilisateur. Valable 72 heures.</span>
    </div>

    <div class="form-actions">
      <button type="submit" class="btn btn-primary">Appliquer la réinitialisation</button>
      <a href="/users" class="btn btn-secondary">Annuler</a>
    </div>
  </form>
</section>
