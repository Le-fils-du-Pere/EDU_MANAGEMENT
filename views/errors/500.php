<!doctype html>
<html lang="fr">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= e($title ?? 'Erreur interne') ?></title>
</head>
<body style="font-family: system-ui, sans-serif; margin: 3rem auto; max-width: 600px; padding: 0 1rem; color: #13294B;">
  <main>
    <h1><?= e($title ?? 'Erreur interne') ?></h1>
    <p><?= e($message ?? 'Une erreur interne est survenue.') ?></p>
    <?php if (!empty($detail)): ?>
      <pre style="background: #F1F5F9; padding: 1rem; overflow-x: auto;"><?= e($detail) ?></pre>
    <?php endif; ?>
    <p><a href="/">Retour à l’accueil</a></p>
  </main>
</body>
</html>
