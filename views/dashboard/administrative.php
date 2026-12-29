<?php

declare(strict_types=1);

/**
 * Tableau de bord ADMIN et ADMINISTRATIF (EF-30).
 */
use App\Core\View;
use App\Models\Attendance;
use App\Models\Task;

$staffTotal = array_sum(array_column($headcount, 'total'));
$attended = $attendance['present'] + $attendance['retard'];
$attendanceBars = [];
foreach (Attendance::STATUS_LABELS as $key => $label) {
    $attendanceBars[$label] = $attendance[$key];
}
$attendanceBars['Non saisi'] = $attendance['non_saisi'];
$taskBars = [];
foreach (Task::STATUS_LABELS as $key => $label) {
    $taskBars[$label] = $tasksByStatus[$key];
}
$departmentBars = array_column($headcount, 'total', 'department_name');
?>
<?= View::render('partials/banner', ['heading' => 'Bonjour, ' . $user['name'], 'text' => 'Voici l’activité de l’établissement aujourd’hui.', 'image' => 'equipe.webp']) ?>

<section class="kpi-grid is-auto" aria-label="Indicateurs du jour">
  <a class="kpi-card" href="/staff?status=actif">
    <span class="kpi-label">Effectif actif</span>
    <span class="kpi-value"><?= e($staffTotal) ?></span>
    <span class="kpi-meta">Dossiers du personnel non archivés</span>
  </a>
  <a class="kpi-card" href="/departments">
    <span class="kpi-label">Départements</span>
    <span class="kpi-value"><?= e(count($headcount)) ?></span>
    <span class="kpi-meta">Voir la liste</span>
  </a>
  <a class="kpi-card" href="/attendance">
    <span class="kpi-label">Présences du jour</span>
    <span class="kpi-value"><?= e($attended) ?> / <?= e($staffTotal) ?></span>
    <span class="kpi-meta"><?= $attendance['non_saisi'] > 0 ? e($attendance['non_saisi']) . ' non saisie(s)' : 'Saisie complète' ?></span>
  </a>
  <a class="kpi-card" href="/leaves?status=en_attente">
    <span class="kpi-label">Congés en attente</span>
    <span class="kpi-value"><?= e($pendingLeaves) ?></span>
    <span class="kpi-meta">Demandes sans décision</span>
  </a>
  <a class="kpi-card" href="/tasks?overdue=1">
    <span class="kpi-label">Tâches en retard</span>
    <span class="kpi-value<?= $overdueTotal > 0 ? ' is-danger' : '' ?>"><?= e($overdueTotal) ?></span>
    <span class="kpi-meta">Échéance passée, non terminées</span>
  </a>
</section>

<div class="dashboard-grid">
  <section class="card" aria-labelledby="dash-attendance">
    <div class="card-header"><h2 id="dash-attendance" class="card-title">Présences du <?= e(date('d/m/Y')) ?></h2></div>
    <?= View::render('partials/bars', ['bars' => $attendanceBars, 'max' => $staffTotal]) ?>
  </section>

  <section class="card" aria-labelledby="dash-tasks">
    <div class="card-header"><h2 id="dash-tasks" class="card-title">Tâches par statut</h2></div>
    <?= View::render('partials/bars', ['bars' => $taskBars, 'max' => array_sum($taskBars)]) ?>
  </section>

  <section class="card" aria-labelledby="dash-departments">
    <div class="card-header"><h2 id="dash-departments" class="card-title">Effectif par département</h2></div>
    <?php if ($departmentBars === []): ?>
      <p>Aucun département enregistré.</p>
    <?php else: ?>
      <?= View::render('partials/bars', ['bars' => $departmentBars, 'max' => max($departmentBars)]) ?>
    <?php endif; ?>
  </section>

  <section class="card" aria-labelledby="dash-overdue">
    <div class="card-header">
      <h2 id="dash-overdue" class="card-title">Tâches en retard</h2>
      <?php if ($overdueTotal > count($overdueTasks)): ?>
        <a href="/tasks?overdue=1" class="btn btn-secondary btn-sm">Voir les <?= e($overdueTotal) ?></a>
      <?php endif; ?>
    </div>
    <?php if ($overdueTasks === []): ?>
      <p>Aucune tâche en retard.</p>
    <?php else: ?>
      <ul class="notif-list">
        <?php foreach ($overdueTasks as $task): ?>
          <li class="notif-item">
            <div class="notif-body">
              <p><a href="/tasks/show?id=<?= e($task['task_id']) ?>"><?= e($task['title']) ?></a></p>
              <p class="form-hint"><?= e($task['assignee_name']) ?>, échéance le <?= e(date('d/m/Y', (int) strtotime((string) $task['due_date']))) ?></p>
            </div>
          </li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
  </section>
</div>
