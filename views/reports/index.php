<?php

declare(strict_types=1);

/**
 * Rapports filtrables (EF-31) avec export et impression du même contenu (EF-32).
 */
use App\Core\View;
use App\Models\Report;
?>
<?= View::render('partials/banner', ['heading' => 'Suivre l’activité en chiffres', 'text' => 'Choisissez un rapport et une période, puis imprimez-le ou exportez-le.', 'image' => 'rapports.webp']) ?>

<section class="card" aria-labelledby="report-filter-title">
  <div class="card-header"><h2 id="report-filter-title" class="card-title">Choisir un rapport</h2></div>

  <form method="get" action="/reports" class="filter-bar">
    <div class="form-group">
      <label for="type">Rapport</label>
      <select id="type" name="type">
        <?php foreach ($types as $key => $label): ?>
          <option value="<?= e($key) ?>"<?= $key === $type ? ' selected' : '' ?>><?= e($label) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="form-group">
      <label for="from">Du</label>
      <input type="date" id="from" name="from" value="<?= e($from) ?>" required>
    </div>
    <div class="form-group">
      <label for="to">Au</label>
      <input type="date" id="to" name="to" value="<?= e($to) ?>" required>
    </div>
    <div class="form-group">
      <label for="department_id">Département</label>
      <select id="department_id" name="department_id">
        <option value="0">Tous les départements</option>
        <?php foreach ($departments as $department): ?>
          <option value="<?= e($department['department_id']) ?>"<?= (int) $department['department_id'] === $departmentId ? ' selected' : '' ?>><?= e($department['department_name']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="form-actions" style="padding-top: 0;">
      <button type="submit" class="btn btn-navy">Afficher</button>
    </div>
  </form>
</section>

<?php foreach ($errors as $error): ?>
  <div class="alert alert-error" role="alert"><?= e($error) ?></div>
<?php endforeach; ?>

<?php if ($report !== null): ?>
  <section class="card" aria-labelledby="report-title">
    <div class="card-header">
      <div>
        <h2 id="report-title" class="card-title"><?= e(Report::TYPES[$type]) ?></h2>
        <p class="card-subtitle"><?= e(count($report['rows'])) ?> ligne(s). <?= e(Report::NOTES[$type]) ?></p>
      </div>
      <div class="form-actions" style="padding-top: 0;">
        <a href="/reports/print?<?= e($query) ?>" class="btn btn-secondary btn-sm">Version imprimable</a>
        <a href="/reports/export?<?= e($query) ?>" class="btn btn-primary btn-sm">Exporter en CSV</a>
      </div>
    </div>
    <div class="table-wrapper">
      <?= View::render('reports/table', ['report' => $report]) ?>
    </div>
  </section>
<?php endif; ?>
