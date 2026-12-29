<?php

declare(strict_types=1);

/**
 * Détail d'une tâche, formulaire de transition/avancement et historique horodaté (EF-18 à EF-21).
 */
$t = is_array($task ?? null) ? $task : [];
$history = is_array($updates ?? null) ? $updates : [];
$allowed = is_array($transitions ?? null) ? $transitions : [];
$sLabels = is_array($statusLabels ?? null) ? $statusLabels : [];
$pLabels = is_array($priorityLabels ?? null) ? $priorityLabels : [];
$overdue = !empty($isOverdue);
$allowComment = !empty($canComment);
$allowProgressEdit = !empty($canEditProgress);
$status = (string) ($t['status'] ?? 'a_faire');
$progress = max(0, min(100, (int) ($t['progress'] ?? 0)));
?>
<section class="card" aria-labelledby="task-detail-title">
  <div class="card-header">
    <div>
      <h2 id="task-detail-title" class="card-title"><?= e($t['title'] ?? '') ?></h2>
      <p class="card-subtitle">
        Responsable : <strong><?= e($t['assignee_name'] ?? '—') ?></strong> ·
        Créée par : <?= e($t['creator_username'] ?? '—') ?> ·
        Échéance : <span class="tabular-nums"><?= e($t['due_date'] ?? '—') ?></span>
      </p>
    </div>
    <a href="/tasks" class="btn btn-secondary">Retour aux tâches</a>
  </div>

  <div class="kpi-grid" style="margin-bottom: 1rem;">
    <div class="kpi-card">
      <p class="kpi-label">Statut</p>
      <p class="kpi-value" style="font-size: 1.15rem;"><?= e($sLabels[$status] ?? $status) ?></p>
      <?php if ($overdue): ?>
        <span class="badge badge-danger">En retard</span>
      <?php endif; ?>
    </div>
    <div class="kpi-card">
      <p class="kpi-label">Priorité</p>
      <p class="kpi-value" style="font-size: 1.15rem;"><?= e($pLabels[$t['priority'] ?? 'normale'] ?? '') ?></p>
    </div>
    <div class="kpi-card">
      <p class="kpi-label">Avancement</p>
      <p class="kpi-value tabular-nums" style="font-size: 1.15rem;"><?= e($progress) ?> %</p>
      <div class="bar-track" style="margin-top: 0.4rem;">
        <div class="bar-fill is-teal" style="width: <?= e($progress) ?>%;"></div>
      </div>
    </div>
    <div class="kpi-card">
      <p class="kpi-label">Département</p>
      <p class="kpi-value" style="font-size: 1.05rem;"><?= e(($t['department_name'] ?? '') !== '' ? $t['department_name'] : 'Non précisé') ?></p>
    </div>
  </div>

  <?php if (!empty($t['description'])): ?>
    <p style="line-height: 1.6; color: #334155;"><?= nl2br(e($t['description'])) ?></p>
  <?php else: ?>
    <p class="form-hint">Aucune description complémentaire fournie.</p>
  <?php endif; ?>
</section>

<?php if ($allowComment || $allowed !== []): ?>
  <section class="card" aria-labelledby="task-transition-title">
    <div class="card-header">
      <div>
        <h2 id="task-transition-title" class="card-title">Mettre à jour le statut ou l’avancement</h2>
        <p class="card-subtitle">Seules les transitions autorisées par votre rôle et le cycle de vie sont proposées. Un commentaire est obligatoire en cas de renvoi.</p>
      </div>
    </div>

    <form method="post" action="/tasks/status" class="form-grid">
      <input type="hidden" name="csrf_token" value="<?= e($csrfToken ?? '') ?>">
      <input type="hidden" name="task_id" value="<?= e($t['task_id'] ?? 0) ?>">

      <div class="form-group">
        <label for="new_status">Transition de statut</label>
        <select id="new_status" name="new_status">
          <option value="<?= e($status) ?>">Conserver : <?= e($sLabels[$status] ?? $status) ?></option>
          <?php foreach ($allowed as $tr): ?>
            <option value="<?= e($tr['status']) ?>"><?= e($tr['label']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>

      <div class="form-group">
        <label for="progress">Avancement (0 à 100 %)</label>
        <input
          type="number"
          id="progress"
          name="progress"
          min="0"
          max="100"
          value="<?= e($progress) ?>"
          <?= $allowProgressEdit ? '' : 'readonly' ?>
        >
      </div>

      <div class="form-group form-group-full">
        <label for="comment">Commentaire (obligatoire en cas de renvoi « terminée → en cours »)</label>
        <textarea id="comment" name="comment" rows="3" maxlength="5000" placeholder="Précisez l’avancement, le livrable ou le motif du renvoi…"></textarea>
      </div>

      <div class="form-actions form-group-full">
        <button type="submit" class="btn btn-primary">Enregistrer la mise à jour</button>
      </div>
    </form>
  </section>
<?php endif; ?>

<section class="card" aria-labelledby="task-history-title">
  <div class="card-header">
    <h2 id="task-history-title" class="card-title">Historique et commentaires</h2>
    <span class="form-hint tabular-nums"><?= e(count($history)) ?> entrée(s)</span>
  </div>

  <div class="table-wrapper">
    <table class="data-table">
      <thead>
        <tr>
          <th>Date</th>
          <th>Auteur</th>
          <th>Transition</th>
          <th>Avancement</th>
          <th>Commentaire</th>
        </tr>
      </thead>
      <tbody>
        <?php if ($history === []): ?>
          <tr>
            <td colspan="5">Aucun historique enregistré pour cette tâche.</td>
          </tr>
        <?php else: ?>
          <?php foreach ($history as $item): ?>
            <tr>
              <td class="tabular-nums"><?= e($item['created_at']) ?></td>
              <td><?= e($item['author_username']) ?></td>
              <td>
                <?= e($sLabels[$item['old_status']] ?? $item['old_status']) ?>
                → <strong><?= e($sLabels[$item['new_status']] ?? $item['new_status']) ?></strong>
              </td>
              <td class="tabular-nums"><?= e($item['progress']) ?> %</td>
              <td><?= e(($item['comment'] ?? '') !== '' ? $item['comment'] : '—') ?></td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</section>
