<?php

declare(strict_types=1);

/**
 * Page d'erreur HTTP 403 (Accès refusé / CSRF invalide).
 * Compatible rendu intégré dans layout.php et rendu autonome si non connecté.
 */
$errorTitle = (string) ($title ?? 'Accès refusé');
$errorMessage = (string) ($message ?? 'Vous n’avez pas les droits nécessaires pour accéder à cette page.');
$isStandalone = !isset($user) || $user === null;
?>
<?php if ($isStandalone): ?>
<!doctype html>
<html lang="fr">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= e($errorTitle) ?></title>
  <link rel="stylesheet" href="/assets/css/style.css">
</head>
<body>
  <main class="auth-page">
<?php endif; ?>
    <section class="card" aria-labelledby="error-403-title"<?= $isStandalone ? ' style="max-width: 460px; width: 100%;"' : '' ?>>
      <div class="card-header">
        <div>
          <h2 id="error-403-title" class="card-title"><?= e($errorTitle) ?> (HTTP 403)</h2>
          <p class="card-subtitle">Contrôle de sécurité côté serveur — ENF-03 / ENF-05</p>
        </div>
        <span class="badge badge-danger">403</span>
      </div>
      <p><?= e($errorMessage) ?></p>
      <div class="form-actions">
        <a href="<?= $isStandalone ? '/login' : '/' ?>" class="btn btn-primary">
          <?= $isStandalone ? 'Retour à la connexion' : 'Retour au tableau de bord' ?>
        </a>
      </div>
    </section>
<?php if ($isStandalone): ?>
  </main>
</body>
</html>
<?php endif; ?>
