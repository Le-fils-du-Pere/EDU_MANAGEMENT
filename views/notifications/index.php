<?php

declare(strict_types=1);

/**
 * Notifications de l'utilisateur connecté (EF-29).
 * L'ouverture passe par un POST, car elle modifie l'état « lue ».
 */
$listRows = is_array($rows ?? null) ? $rows : [];
$currentPage = (int) ($page ?? 1);
$totalPages = (int) ($pages ?? 1);
$onlyUnread = !empty($unreadOnly);
$unreadTotal = (int) ($user['unread_notifications'] ?? 0);

$pageUrl = static function (int $target) use ($onlyUnread): string {
    $params = array_filter(['unread' => $onlyUnread ? '1' : '', 'page' => $target > 1 ? (string) $target : '']);
    return '/notifications' . ($params !== [] ? '?' . http_build_query($params) : '');
};
?>
<section class="card" aria-labelledby="notif-title">
  <div class="card-header">
    <div>
      <h2 id="notif-title" class="card-title"><?= $onlyUnread ? 'Notifications non lues' : 'Toutes mes notifications' ?></h2>
      <p class="card-subtitle"><?= e($total ?? 0) ?> notification(s) dans cette liste, <?= e($unreadTotal) ?> non lue(s) au total.</p>
    </div>
    <div class="form-actions">
      <?php if ($onlyUnread): ?>
        <a href="/notifications" class="btn btn-secondary btn-sm">Tout afficher</a>
      <?php else: ?>
        <a href="/notifications?unread=1" class="btn btn-secondary btn-sm">Non lues seulement</a>
      <?php endif; ?>
      <?php if ($unreadTotal > 0): ?>
        <form method="post" action="/notifications/read-all">
          <input type="hidden" name="csrf_token" value="<?= e($csrfToken ?? '') ?>">
          <button type="submit" class="btn btn-navy btn-sm">Tout marquer comme lu</button>
        </form>
      <?php endif; ?>
    </div>
  </div>

  <?php if ($listRows === []): ?>
    <p><?= $onlyUnread ? 'Vous avez tout lu.' : 'Vous n’avez encore reçu aucune notification.' ?></p>
  <?php else: ?>
    <ul class="notif-list">
      <?php foreach ($listRows as $row): ?>
        <?php
        $isUnread = (int) $row['read_status'] === 0;
        $hasLink = (string) ($row['link'] ?? '') !== '';
        ?>
        <li class="notif-item<?= $isUnread ? ' is-unread' : '' ?>">
          <div class="notif-body">
            <p><?= e($row['message']) ?></p>
            <p class="form-hint tabular-nums">
              <?= e(date('d/m/Y à H:i', (int) strtotime((string) $row['date']))) ?>
              <?php if ($isUnread): ?><span class="badge badge-warning">Non lue</span><?php endif; ?>
            </p>
          </div>
          <?php if ($hasLink || $isUnread): ?>
            <form method="post" action="/notifications/open">
              <input type="hidden" name="csrf_token" value="<?= e($csrfToken ?? '') ?>">
              <input type="hidden" name="notification_id" value="<?= e($row['notification_id']) ?>">
              <button type="submit" class="btn btn-secondary btn-sm"><?= $hasLink ? 'Ouvrir' : 'Marquer comme lue' ?></button>
            </form>
          <?php endif; ?>
        </li>
      <?php endforeach; ?>
    </ul>
  <?php endif; ?>
</section>

<?php if ($totalPages > 1): ?>
  <nav class="pagination" aria-label="Pagination des notifications">
    <span class="tabular-nums">Page <?= e($currentPage) ?> sur <?= e($totalPages) ?></span>
    <div class="pagination-links">
      <?php if ($currentPage > 1): ?><a href="<?= e($pageUrl($currentPage - 1)) ?>" class="page-link">Précédente</a><?php endif; ?>
      <?php if ($currentPage < $totalPages): ?><a href="<?= e($pageUrl($currentPage + 1)) ?>" class="page-link">Suivante</a><?php endif; ?>
    </div>
  </nav>
<?php endif; ?>
