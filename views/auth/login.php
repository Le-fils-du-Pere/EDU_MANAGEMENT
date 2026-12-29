<?php

declare(strict_types=1);

/**
 * Page de connexion autonome (EF-01, EF-02, sans JavaScript).
 */
$siteName = \App\Models\Setting::institution()['name'];
$flashMessages = is_array($flashes ?? null) ? $flashes : [];
$identifierValue = (string) ($oldIdentifier ?? '');
?>
<!doctype html>
<html lang="fr">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Connexion — <?= e($siteName) ?></title>
  <link rel="stylesheet" href="/assets/css/style.css">
</head>
<body>
  <main class="auth-page">
    <!-- Photo décorative en CSS : non téléchargée sur téléphone -->
    <div class="auth-visual" aria-hidden="true"></div>
    <div class="auth-panel">
    <section class="auth-card" aria-labelledby="login-title">
      <p class="form-hint"><?= e($siteName) ?></p>
      <h1 id="login-title" class="auth-title">Connexion</h1>
      <p class="card-subtitle">Accès réservé au personnel et à la direction.</p>

      <?php if ($flashMessages !== []): ?>
        <div class="flash-stack" role="alert" style="margin-top: 1rem;">
          <?php foreach ($flashMessages as $flash): ?>
            <?php
            $flashType = in_array($flash['type'], ['success', 'error', 'warning', 'info'], true)
                ? $flash['type']
                : 'info';
            ?>
            <div class="alert alert-<?= e($flashType) ?>"><?= e($flash['message']) ?></div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>

      <form method="post" action="/login" class="form-grid" style="margin-top: 1.1rem;">
        <input type="hidden" name="csrf_token" value="<?= e($csrfToken ?? '') ?>">

        <div class="form-group">
          <label for="identifier">Nom d’utilisateur ou e-mail</label>
          <input
            type="text"
            id="identifier"
            name="identifier"
            value="<?= e($identifierValue) ?>"
            autocomplete="username"
            required
            autofocus
          >
        </div>

        <div class="form-group">
          <label for="password">Mot de passe</label>
          <input
            type="password"
            id="password"
            name="password"
            autocomplete="current-password"
            required
          >
          <span class="form-hint">Le compte est bloqué 15 minutes après 5 échecs consécutifs.</span>
        </div>

        <div class="form-actions">
          <button type="submit" class="btn btn-primary" style="width: 100%;">Se connecter</button>
        </div>
      </form>
    </section>
    </div>
  </main>
</body>
</html>
