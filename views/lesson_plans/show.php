<?php

declare(strict_types=1);

use App\Core\Csrf;
use App\Models\LessonPlan;

/**
 * Détail d'un plan de cours avec soumission, validation ou renvoi commenté (EF-27 et EF-28).
 */
$item = is_array($plan ?? null) ? $plan : [];
$status = (string) ($item['status'] ?? 'brouillon');
$allowEdit = !empty($canEdit);
$allowSubmit = !empty($canSubmit);
$allowReview = !empty($canReview);
$ownerFlag = !empty($isOwner);

$statusBadgeClass = match ($status) {
    'valide' => 'badge badge-ok',
    'soumis' => 'badge badge-info',
    'a_corriger' => 'badge badge-warning',
    default => 'badge badge-muted',
};
?>
<section class="card" aria-labelledby="lp-detail-title">
  <div class="card-header">
    <div>
      <h2 id="lp-detail-title" class="card-title"><?= e($item['topic'] ?? 'Plan de cours') ?></h2>
      <p class="card-subtitle">
        <?= e($item['subject_name'] ?? '') ?> · <?= e($item['date'] ?? '') ?> · <?= e($item['staff_name'] ?? '') ?>
      </p>
    </div>
    <div style="display: flex; flex-wrap: wrap; gap: 0.5rem; align-items: center;">
      <span class="<?= e($statusBadgeClass) ?>"><?= e(LessonPlan::statusLabel($status)) ?></span>
      <a href="/lesson-plans" class="btn btn-secondary btn-sm">Retour à la liste</a>
    </div>
  </div>

  <dl class="detail-list cols-2">
    <div>
      <dt>Enseignant</dt>
      <dd><?= e($item['staff_name'] ?? '—') ?></dd>
    </div>
    <div>
      <dt>Matière</dt>
      <dd><?= e($item['subject_name'] ?? '—') ?></dd>
    </div>
    <div>
      <dt>Département</dt>
      <dd><?= e($item['department_name'] ?? '—') ?></dd>
    </div>
    <div>
      <dt>Date prévue</dt>
      <dd><?= e($item['date'] ?? '—') ?></dd>
    </div>
  </dl>

  <div class="detail-body">
    <h3>Contenu pédagogique</h3>
    <p><?= nl2br(e($item['content'] ?? '')) ?></p>
  </div>

  <?php if (in_array($status, ['valide', 'a_corriger'], true)): ?>
    <div class="alert <?= $status === 'a_corriger' ? 'alert-warning' : 'alert-success' ?>">
      <strong>Décision pédagogique :</strong>
      <?= e(LessonPlan::statusLabel($status)) ?>
      <?php if (!empty($item['reviewer_name']) || !empty($item['reviewer_username'])): ?>
        par <?= e($item['reviewer_name'] ?? $item['reviewer_username']) ?>
      <?php endif; ?>
      <?php if (!empty($item['review_comment'])): ?>
        <br><span>Commentaire : <?= nl2br(e($item['review_comment'])) ?></span>
      <?php endif; ?>
    </div>
  <?php endif; ?>

  <?php if ($allowEdit || $allowSubmit): ?>
    <div class="form-actions">
      <?php if ($allowEdit): ?>
        <a href="/lesson-plans/edit?id=<?= e($item['plan_id']) ?>" class="btn btn-secondary">Modifier le plan</a>
      <?php endif; ?>
      <?php if ($allowSubmit): ?>
        <form method="post" action="/lesson-plans/submit" style="display: inline;">
          <?= Csrf::field() ?>
          <input type="hidden" name="plan_id" value="<?= e($item['plan_id']) ?>">
          <button type="submit" class="btn btn-primary">Soumettre pour validation</button>
        </form>
      <?php endif; ?>
    </div>
  <?php endif; ?>
</section>

<?php if ($allowReview): ?>
  <section class="card" aria-labelledby="lp-review-title">
    <div class="card-header">
      <div>
        <h2 id="lp-review-title" class="card-title">Validation pédagogique (EF-28)</h2>
        <p class="card-subtitle">Le commentaire est obligatoire en cas de renvoi à corriger.</p>
      </div>
    </div>

    <form method="post" action="/lesson-plans/review" class="form-grid">
      <?= Csrf::field() ?>
      <input type="hidden" name="plan_id" value="<?= e($item['plan_id']) ?>">

      <div class="form-group form-group-full">
        <label for="review_comment">Commentaire (obligatoire si renvoi)</label>
        <textarea
          id="review_comment"
          name="review_comment"
          rows="4"
          maxlength="5000"
          placeholder="Précisez les points validés ou les corrections attendues..."
        ></textarea>
      </div>

      <div class="form-actions form-group-full">
        <button type="submit" name="decision" value="valide" class="btn btn-primary">Valider le plan</button>
        <button type="submit" name="decision" value="a_corriger" class="btn btn-danger">Renvoyer à corriger</button>
      </div>
    </form>
  </section>
<?php elseif ($status === 'soumis' && $ownerFlag): ?>
  <section class="card">
    <p class="form-hint">
      Ce plan est en attente de validation. Conformément à la règle métier, vous ne pouvez pas valider ni renvoyer votre propre plan de cours.
    </p>
  </section>
<?php endif; ?>
