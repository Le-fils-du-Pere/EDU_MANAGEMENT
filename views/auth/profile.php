<?php

declare(strict_types=1);

/**
 * Profil utilisateur (EF-07) : coordonnées éditables si lié à un dossier staff,
 * rôle en lecture seule, accès au changement de mot de passe.
 */
$acct = is_array($account ?? null) ? $account : [];
$hasStaff = !empty($acct['staff_id']);
?>
<section class="card" aria-labelledby="profile-info-title">
  <div class="card-header">
    <div>
      <h2 id="profile-info-title" class="card-title">Informations du compte</h2>
      <p class="card-subtitle">Votre rôle et votre statut ne peuvent être modifiés que par un administrateur.</p>
    </div>
    <span class="badge badge-info"><?= e($roleLabel ?? 'Utilisateur') ?></span>
  </div>

  <dl class="detail-list cols-2">
    <div>
      <dt>Nom d’utilisateur</dt>
      <dd><?= e($acct['username'] ?? '') ?></dd>
    </div>
    <div>
      <dt>Adresse e-mail</dt>
      <dd><?= e($acct['email'] ?? '') ?></dd>
    </div>
    <div>
      <dt>Rôle attribué</dt>
      <dd><?= e($roleLabel ?? '') ?></dd>
    </div>
    <div>
      <dt>Dernière connexion</dt>
      <dd class="tabular-nums"><?= e($acct['last_login_at'] ?? '—') ?></dd>
    </div>
    <?php if ($hasStaff): ?>
      <div>
        <dt>Nom du dossier personnel</dt>
        <dd><?= e($acct['staff_name'] ?? '') ?></dd>
      </div>
      <div>
        <dt>Fonction</dt>
        <dd><?= e($acct['staff_position'] ?? '—') ?></dd>
      </div>
    <?php endif; ?>
  </dl>
</section>

<?php if ($hasStaff): ?>
  <section class="card" aria-labelledby="profile-edit-title">
    <div class="card-header">
      <div>
        <h2 id="profile-edit-title" class="card-title">Mettre à jour mes coordonnées</h2>
        <p class="card-subtitle">Seuls le téléphone et l’adresse sont modifiables depuis votre profil.</p>
      </div>
    </div>

    <form method="post" action="/profile" class="form-grid cols-2">
      <input type="hidden" name="csrf_token" value="<?= e($csrfToken ?? '') ?>">

      <div class="form-group">
        <label for="phone">Téléphone</label>
        <input type="tel" id="phone" name="phone" maxlength="40" value="<?= e($acct['staff_phone'] ?? '') ?>">
      </div>

      <div class="form-group">
        <label for="address">Adresse</label>
        <input type="text" id="address" name="address" maxlength="255" value="<?= e($acct['staff_address'] ?? '') ?>">
      </div>

      <div class="form-actions">
        <button type="submit" class="btn btn-primary">Enregistrer mes coordonnées</button>
      </div>
    </form>
  </section>
<?php endif; ?>

<section class="card" aria-labelledby="profile-security-title">
  <div class="card-header">
    <div>
      <h2 id="profile-security-title" class="card-title">Sécurité du mot de passe</h2>
      <p class="card-subtitle">Modifiez régulièrement votre mot de passe (10 caractères minimum).</p>
    </div>
  </div>
  <a href="/password" class="btn btn-secondary">Changer mon mot de passe</a>
</section>
