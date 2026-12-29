<?php

declare(strict_types=1);

/**
 * Tableau de bord PEDAGOGIQUE, avec les indicateurs de coordination si l'option est active (EF-30).
 */
use App\Core\View;
use App\Models\LessonPlan;
use App\Models\Task;
use App\Models\Timetable;
?>
<?= View::render('partials/banner', ['heading' => 'Bonjour, ' . $user['name'], 'text' => 'Voici vos cours, vos plans et vos tâches du moment.', 'image' => 'equipe.webp']) ?>

<?php if ($staffId <= 0): ?>
<div class="alert alert-warning">
  Votre compte n’est rattaché à aucun dossier du personnel. Contactez l’administrateur pour voir vos cours, vos plans et vos tâches.
</div>
<?php
return;
endif;

$planBars = [];
foreach (LessonPlan::STATUS_LABELS as $key => $label) {
    $planBars[$label] = $plansByStatus[$key];
}
$taskBars = [];
foreach (Task::STATUS_LABELS as $key => $label) {
    $taskBars[$label] = $myTasksByStatus[$key];
}
$openTaskTotal = 0;
foreach (Task::OPEN_STATUSES as $key) {
    $openTaskTotal += $myTasksByStatus[$key];
}
$ownTimetableUrl = $isCoordinator ? '/timetables?view=teacher&value=' . $staffId : '/timetables';
$ownPlansUrl = $isCoordinator ? '/lesson-plans?staff_id=' . $staffId : '/lesson-plans';
?>
<section class="kpi-grid is-auto" aria-label="Indicateurs du jour">
  <a class="kpi-card" href="<?= e($ownTimetableUrl) ?>">
    <span class="kpi-label">Cours du jour</span>
    <span class="kpi-value"><?= e(count($todaySlots)) ?></span>
    <span class="kpi-meta"><?= e($todayLabel) ?> <?= e(date('d/m/Y')) ?></span>
  </a>
  <a class="kpi-card" href="/assignments?staff_id=<?= e($staffId) ?>">
    <span class="kpi-label">Mes affectations</span>
    <span class="kpi-value"><?= e($assignmentTotal) ?></span>
    <span class="kpi-meta">Matières et classes confiées</span>
  </a>
  <a class="kpi-card" href="<?= e($ownPlansUrl) ?>">
    <span class="kpi-label">Mes plans de cours</span>
    <span class="kpi-value"><?= e(array_sum($plansByStatus)) ?></span>
    <span class="kpi-meta"><?= e($plansByStatus['a_corriger']) ?> à corriger</span>
  </a>
  <?php if ($isCoordinator): ?>
    <a class="kpi-card" href="/lesson-plans?status=soumis">
      <span class="kpi-label">Plans à valider</span>
      <span class="kpi-value"><?= e($plansToReview) ?></span>
      <span class="kpi-meta">Hors vos propres plans</span>
    </a>
  <?php endif; ?>
  <a class="kpi-card" href="/tasks?assigned_to=<?= e($staffId) ?>">
    <span class="kpi-label">Mes tâches ouvertes</span>
    <span class="kpi-value"><?= e($openTaskTotal) ?></span>
    <span class="kpi-meta">À faire ou en cours</span>
  </a>
  <a class="kpi-card" href="/tasks?overdue=1">
    <span class="kpi-label">Tâches en retard</span>
    <span class="kpi-value<?= $overdueTotal > 0 ? ' is-danger' : '' ?>"><?= e($overdueTotal) ?></span>
    <span class="kpi-meta"><?= $isCoordinator ? 'Les vôtres et celles du département' : 'Échéance passée, non terminées' ?></span>
  </a>
</section>

<div class="dashboard-grid">
  <section class="card" aria-labelledby="dash-courses">
    <div class="card-header"><h2 id="dash-courses" class="card-title">Mes cours du jour</h2></div>
    <?php if ($todaySlots === []): ?>
      <p>Aucun cours prévu aujourd’hui.</p>
    <?php else: ?>
      <ul class="notif-list">
        <?php foreach ($todaySlots as $slot): ?>
          <li class="notif-item">
            <div class="notif-body">
              <p><strong class="tabular-nums"><?= e(Timetable::formatTime((string) $slot['start_time'])) ?> à <?= e(Timetable::formatTime((string) $slot['end_time'])) ?></strong>, <?= e($slot['subject_name']) ?></p>
              <p class="form-hint">Classe <?= e($slot['class_label']) ?>, <?= e($slot['room']) ?></p>
            </div>
          </li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
  </section>

  <section class="card" aria-labelledby="dash-open-tasks">
    <div class="card-header"><h2 id="dash-open-tasks" class="card-title">Mes tâches ouvertes</h2></div>
    <?php if ($myOpenTasks === []): ?>
      <p>Aucune tâche ouverte.</p>
    <?php else: ?>
      <ul class="notif-list">
        <?php foreach ($myOpenTasks as $task): ?>
          <?php $progress = bar_percent((int) $task['progress'], 100); ?>
          <li class="notif-item">
            <div class="notif-body">
              <p><a href="/tasks/show?id=<?= e($task['task_id']) ?>"><?= e($task['title']) ?></a></p>
              <p class="form-hint">
                Échéance le <?= e(date('d/m/Y', (int) strtotime((string) $task['due_date']))) ?>, avancement <?= e($progress) ?> %
                <?php if (Task::isOverdue((string) $task['due_date'], (string) $task['status'])): ?><span class="badge badge-danger">En retard</span><?php endif; ?>
              </p>
              <div class="bar-track" aria-hidden="true"><div class="bar-fill" style="width: <?= e($progress) ?>%;"></div></div>
            </div>
          </li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
  </section>

  <section class="card" aria-labelledby="dash-plans">
    <div class="card-header"><h2 id="dash-plans" class="card-title">Mes plans de cours par statut</h2></div>
    <?= View::render('partials/bars', ['bars' => $planBars, 'max' => array_sum($planBars)]) ?>
  </section>

  <section class="card" aria-labelledby="dash-my-tasks">
    <div class="card-header"><h2 id="dash-my-tasks" class="card-title">Mes tâches par statut</h2></div>
    <?= View::render('partials/bars', ['bars' => $taskBars, 'max' => array_sum($taskBars)]) ?>
  </section>

  <section class="card" aria-labelledby="dash-assignments">
    <div class="card-header"><h2 id="dash-assignments" class="card-title">Mes affectations</h2></div>
    <?php if ($assignments === []): ?>
      <p>Aucune affectation enregistrée.</p>
    <?php else: ?>
      <ul class="notif-list">
        <?php foreach ($assignments as $assignment): ?>
          <li class="notif-item">
            <div class="notif-body"><p><?= e($assignment['subject_name']) ?></p><p class="form-hint">Classe <?= e($assignment['class_label']) ?></p></div>
          </li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
  </section>
</div>
