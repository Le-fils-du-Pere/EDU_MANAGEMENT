<?php

declare(strict_types=1);

/**
 * Fiche détaillée d'un dossier du personnel (lecture pour le titulaire S/C, gestion ADMIN/ADMINISTRATIF).
 */
$rec = is_array($record ?? null) ? $record : null;
$isManager = !empty($canManage);
?>
<?php if ($rec === null): ?>
  <section class="card">
    <div class="card-header">
      <h2 class="card-title">Aucun dossier lié</h2>
    </div>
    <p>Votre compte utilisateur n’est actuellement rattaché à aucun dossier du personnel. Contactez la direction ou l’administrateur.</p>
  </section>
<?php else: ?>
  <?php $isActive = (string) $rec['status'] === 'actif'; ?>
  <section class="card" aria-labelledby="staff-detail-title">
    <div class="card-header">
      <div>
        <h2 id="staff-detail-title" class="card-title"><?= e($rec['name']) ?></h2>
        <p class="card-subtitle"><?= e($rec['position']) ?> · <?= e($rec['department_name']) ?></p>
      </div>
      <?php if ($isActive): ?>
        <span class="badge badge-ok">Actif</span>
      <?php else: ?>
        <span class="badge badge-muted">Archivé</span>
      <?php endif; ?>
    </div>

    <dl class="detail-list cols-2">
      <div>
        <dt>Adresse e-mail</dt>
        <dd><?= e($rec['email']) ?></dd>
      </div>
      <div>
        <dt>Téléphone</dt>
        <dd><?= e($rec['phone'] ?? '—') ?></dd>
      </div>
      <div>
        <dt>Département</dt>
        <dd><?= e($rec['department_name']) ?></dd>
      </div>
      <div>
        <dt>Fonction</dt>
        <dd><?= e($rec['position']) ?></dd>
      </div>
      <div>
        <dt>Adresse</dt>
        <dd><?= e($rec['address'] ?? '—') ?></dd>
      </div>
      <div>
        <dt>Compte de connexion lié</dt>
        <dd>
          <?php if (!empty($rec['linked_username'])): ?>
            <span class="badge badge-info"><?= e($rec['linked_username']) ?></span>
          <?php else: ?>
            Non lié
          <?php endif; ?>
        </dd>
      </div>
    </dl>

    <div class="form-actions" style="margin-top: 1rem;">
      <?php if ($isManager): ?>
        <a href="/staff/edit?id=<?= e($rec['staff_id']) ?>" class="btn btn-primary">Modifier</a>
        <form method="post" action="/staff/archive" style="display: inline;">
          <input type="hidden" name="csrf_token" value="<?= e($csrfToken ?? '') ?>">
          <input type="hidden" name="staff_id" value="<?= e($rec['staff_id']) ?>">
          <button type="submit" class="btn <?= $isActive ? 'btn-danger' : 'btn-teal' ?>">
            <?= $isActive ? 'Archiver le dossier' : 'Réactiver le dossier' ?>
          </button>
        </form>
        <a href="/staff" class="btn btn-secondary">Retour à la liste</a>
        <?php if ($isActive && !empty($rec['linked_user_id'])): ?>
          <p class="form-hint">Archiver ce dossier désactive aussi le compte lié.</p>
        <?php endif; ?>
      <?php else: ?>
        <a href="/profile" class="btn btn-secondary">Modifier mes coordonnées depuis Mon profil</a>
      <?php endif; ?>
    </div>
  </section>
<?php endif; ?>
