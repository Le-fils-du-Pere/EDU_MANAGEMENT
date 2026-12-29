<!doctype html>
<html lang="fr">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= e($title ?? 'Page introuvable') ?></title>
</head>
<body style="font-family: system-ui, sans-serif; margin: 3rem auto; max-width: 600px; padding: 0 1rem; color: #13294B;">
  <main>
    <h1><?= e($title ?? 'Page introuvable') ?></h1>
    <p><?= e($message ?? 'La ressource demandée est introuvable.') ?></p>
    <p><a href="/">Retour à l’accueil</a></p>
  </main>
</body>
</html>
