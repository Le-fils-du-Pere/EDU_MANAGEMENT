<?php

declare(strict_types=1);

/**
 * Nom et coordonnées de l'établissement (EF-33, ADMIN uniquement).
 */
?>
<section class="card" aria-labelledby="settings-title" style="max-width: 720px;">
  <div class="card-header">
    <div>
      <h2 id="settings-title" class="card-title">Établissement</h2>
      <p class="card-subtitle">Ces informations apparaissent sur les pages et les documents imprimés.</p>
    </div>
  </div>

  <form method="post" action="/settings" class="form-grid cols-2">
    <input type="hidden" name="csrf_token" value="<?= e($csrfToken ?? '') ?>">

    <div class="form-group form-group-full">
      <label for="name">Nom de l’établissement (obligatoire)</label>
      <input type="text" id="name" name="name" value="<?= e($values['name']) ?>" minlength="3" maxlength="120" required>
    </div>
    <div class="form-group form-group-full">
      <label for="address">Adresse</label>
      <input type="text" id="address" name="address" value="<?= e($values['address']) ?>" maxlength="255">
    </div>
    <div class="form-group">
      <label for="phone">Téléphone</label>
      <input type="tel" id="phone" name="phone" value="<?= e($values['phone']) ?>" maxlength="40">
    </div>
    <div class="form-group">
      <label for="email">E-mail</label>
      <input type="email" id="email" name="email" value="<?= e($values['email']) ?>" maxlength="190">
    </div>

    <div class="form-actions form-group-full">
      <button type="submit" class="btn btn-primary">Enregistrer</button>
    </div>
  </form>
</section>
