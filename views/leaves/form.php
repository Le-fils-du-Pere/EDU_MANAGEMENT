<?php

declare(strict_types=1);

/**
 * Formulaire de dépôt d'une demande de congé (EF-14).
 * Contrôles serveur : fin >= début, aucun chevauchement actif.
 */
?>
<section class="card" aria-labelledby="leave-form-title">
  <div class="card-header">
    <div>
      <h2 id="leave-form-title" class="card-title">Déposer une demande de congé</h2>
      <p class="card-subtitle">La date de fin doit être postérieure ou égale à la date de début, sans chevauchement avec une demande active.</p>
    </div>
    <a href="/leaves" class="btn btn-secondary">Retour à la liste</a>
  </div>

  <form method="post" action="/leaves/create" class="form-grid">
    <input type="hidden" name="csrf_token" value="<?= e($csrfToken ?? '') ?>">

    <div class="form-group">
      <label for="start_date">Date de début *</label>
      <input type="date" id="start_date" name="start_date" required>
    </div>

    <div class="form-group">
      <label for="end_date">Date de fin *</label>
      <input type="date" id="end_date" name="end_date" required>
    </div>

    <div class="form-group form-group-full">
      <label for="reason">Motif de la demande *</label>
      <textarea
        id="reason"
        name="reason"
        rows="4"
        minlength="3"
        maxlength="1000"
        required
        placeholder="Précisez la raison de l’absence souhaitée…"
      ></textarea>
    </div>

    <div class="form-actions form-group-full">
      <button type="submit" class="btn btn-primary">Envoyer la demande</button>
      <a href="/leaves" class="btn btn-secondary">Annuler</a>
    </div>
  </form>
</section>
