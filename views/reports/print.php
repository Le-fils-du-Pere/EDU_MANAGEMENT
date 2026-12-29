<?php

declare(strict_types=1);

/**
 * Version imprimable d'un rapport (EF-32), sans JavaScript.
 */
use App\Core\View;
use App\Models\Report;

$period = sprintf(
    'Du %s au %s, %s',
    date('d/m/Y', (int) strtotime($from)),
    date('d/m/Y', (int) strtotime($to)),
    $departmentId > 0 ? 'département ' . $departmentName : 'tous les départements'
);
?>
<!doctype html>
<html lang="fr">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= e($title) ?></title>
  <link rel="stylesheet" href="/assets/css/style.css">
</head>
<body class="print-page">
  <div class="no-print print-toolbar">
    <a href="/reports?<?= e($query) ?>" class="btn btn-secondary">Retour au rapport</a>
    <span class="form-hint">Utilisez Ctrl+P (ou Cmd+P) pour imprimer ou enregistrer en PDF.</span>
  </div>
  <?= View::render('partials/print_header', ['title' => $title, 'subtitle' => $period]) ?>
  <div class="table-wrapper">
    <?= View::render('reports/table', ['report' => $report]) ?>
  </div>
  <p class="form-hint"><?= e(Report::NOTES[$type]) ?></p>
</body>
</html>
