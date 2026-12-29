<?php

declare(strict_types=1);

/**
 * Liste paginée des comptes utilisateurs (EF-04, ADMIN uniquement).
 */
$listRows = is_array($rows ?? null) ? $rows : [];
$activeFilters = is_array($filters ?? null) ? $filters : [];
$currentPage = (int) ($page ?? 1);
$totalPages = (int) ($pages ?? 1);
$totalItems = (int) ($total ?? 0);
$currentAdminId = (int) ($user['id'] ?? 0);

$queryBase = static function (int $targetPage) use ($activeFilters): string {
    $params = array_filter([
        'q' => (string) ($activeFilters['q'] ?? ''),
        'role' => (string) ($activeFilters['role'] ?? ''),
        'status' => (string) ($activeFilters['status'] ?? ''),
        'page' => $targetPage > 1 ? (string) $targetPage : '',
    ], static fn (string $v): bool => $v !== '');

    return '/users' . ($params !== [] ? '?' . http_build_query($params) : '');
};
?>
<section class="card" aria-labelledby="users-filter-title">
  <div class="card-header">
    <div>
      <h2 id="users-filter-title" class="card-title">Filtrer les comptes</h2>
      <p class="card-subtitle"><?= e($totalItems) ?> compte(s) trouvé(s) · pagination par 25.</p>
    </div>
    <a href="/users/create" class="btn btn-primary">Nouveau compte</a>
  </div>

  <form method="get" action="/users" class="filter-bar">
    <div class="form-group">
      <label for="q">Recherche</label>
      <input type="search" id="q" name="q" value="<?= e($activeFilters['q'] ?? '') ?>" placeholder="Identifiant, e-mail ou nom">
    </div>

    <div class="form-group">
      <label for="role">Rôle</label>
      <select id="role" name="role">
        <option value="">Tous les rôles</option>
        <option value="ADMIN"<?= ($activeFilters['role'] ?? '') === 'ADMIN' ? ' selected' : '' ?>>Administrateur</option>
        <option value="ADMINISTRATIF"<?= ($activeFilters['role'] ?? '') === 'ADMINISTRATIF' ? ' selected' : '' ?>>Administratif</option>
        <option value="PEDAGOGIQUE"<?= ($activeFilters['role'] ?? '') === 'PEDAGOGIQUE' ? ' selected' : '' ?>>Pédagogique</option>
        <option value="COORDINATEUR"<?= ($activeFilters['role'] ?? '') === 'COORDINATEUR' ? ' selected' : '' ?>>Coordinateur</option>
      </select>
    </div>

    <div class="form-group">
      <label for="status">Statut</label>
      <select id="status" name="status">
        <option value="">Tous</option>
        <option value="actif"<?= ($activeFilters['status'] ?? '') === 'actif' ? ' selected' : '' ?>>Actif</option>
        <option value="inactif"<?= ($activeFilters['status'] ?? '') === 'inactif' ? ' selected' : '' ?>>Inactif</option>
      </select>
    </div>

    <div class="form-actions" style="padding-top: 0;">
      <button type="submit" class="btn btn-navy">Filtrer</button>
      <a href="/users" class="btn btn-secondary">Réinitialiser</a>
    </div>
  </form>
</section>

<div class="table-wrapper">
  <table class="data-table">
    <thead>
      <tr>
        <th>Identifiant</th>
        <th>Dossier lié</th>
        <th>Rôle</th>
        <th>Statut</th>
        <th>Sécurité</th>
        <th>Dernière connexion</th>
        <th class="text-right">Actions</th>
      </tr>
    </thead>
    <tbody>
      <?php if ($listRows === []): ?>
        <tr>
          <td colspan="7">Aucun compte ne correspond aux critères sélectionnés.</td>
        </tr>
      <?php else: ?>
        <?php foreach ($listRows as $row): ?>
          <?php
          $isCoord = !empty($row['is_coordinator']);
          $isActive = (string) $row['status'] === 'actif';
          $blockedIps = (int) $row['blocked_ips'];
          $rowId = (int) $row['user_id'];
          $roleText = \App\Core\Auth::roleLabel((string) $row['role'], $isCoord);
          ?>
          <tr>
            <td>
              <strong><?= e($row['username']) ?></strong><br>
              <span class="form-hint"><?= e($row['email']) ?></span>
            </td>
            <td><?= e($row['staff_name'] ?? 'Non lié') ?></td>
            <td><span class="badge badge-info"><?= e($roleText) ?></span></td>
            <td>
              <?php if ($isActive): ?>
                <span class="badge badge-ok">Actif</span>
              <?php else: ?>
                <span class="badge badge-muted">Inactif</span>
              <?php endif; ?>
            </td>
            <td>
              <?php if ($blockedIps > 0): ?>
                <span class="badge badge-danger">Bloqué sur <?= e($blockedIps) ?> adresse(s) IP</span>
              <?php elseif (\App\Core\PasswordPolicy::isTemporaryExpired($row)): ?>
                <span class="badge badge-danger">Mot de passe temporaire expiré</span>
              <?php elseif (!empty($row['must_change_password'])): ?>
                <span class="badge badge-warning">Mot de passe à changer</span>
              <?php elseif ((int) $row['failed_attempts'] > 0): ?>
                <span class="form-hint tabular-nums"><?= e($row['failed_attempts']) ?> échec(s)</span>
              <?php else: ?>
                <span class="form-hint">Normal</span>
              <?php endif; ?>
            </td>
            <td class="tabular-nums"><?= e($row['last_login_at'] ?? '—') ?></td>
            <td class="text-right">
              <div style="display: inline-flex; flex-wrap: wrap; gap: 0.35rem; justify-content: flex-end;">
                <a href="/users/edit?id=<?= e($rowId) ?>" class="btn btn-secondary btn-sm">Modifier</a>
                <a href="/users/reset-password?id=<?= e($rowId) ?>" class="btn btn-secondary btn-sm">Réinit. MDP</a>
                <?php if ($rowId !== $currentAdminId): ?>
                  <form method="post" action="/users/toggle" style="display: inline;">
                    <input type="hidden" name="csrf_token" value="<?= e($csrfToken ?? '') ?>">
                    <input type="hidden" name="user_id" value="<?= e($rowId) ?>">
                    <button type="submit" class="btn <?= $isActive ? 'btn-danger' : 'btn-teal' ?> btn-sm">
                      <?= $isActive ? 'Désactiver' : 'Activer' ?>
                    </button>
                  </form>
                <?php endif; ?>
              </div>
            </td>
          </tr>
        <?php endforeach; ?>
      <?php endif; ?>
    </tbody>
  </table>
</div>

<?php if ($totalPages > 1): ?>
  <nav class="pagination" aria-label="Pagination des comptes">
    <span class="tabular-nums">Page <?= e($currentPage) ?> sur <?= e($totalPages) ?></span>
    <div class="pagination-links">
      <?php for ($p = 1; $p <= $totalPages; $p++): ?>
        <a
          href="<?= e($queryBase($p)) ?>"
          class="page-link<?= $p === $currentPage ? ' is-current' : '' ?>"
          <?= $p === $currentPage ? 'aria-current="page"' : '' ?>
        ><?= e($p) ?></a>
      <?php endfor; ?>
    </div>
  </nav>
<?php endif; ?>
