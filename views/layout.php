<?php

declare(strict_types=1);

/**
 * Gabarit principal HTML/CSS (aucun JavaScript).
 * Le menu mobile fonctionne par une case à cocher CSS (#nav-toggle).
 * Les liens affichés respectent la matrice RBAC de la section 3 du SRS.
 *
 * Variables attendues :
 * - $title (string) : titre de la page
 * - $content (string) : HTML déjà généré par la vue
 * - $institution (array, optionnel) : nom et coordonnées, lus dans les paramètres par défaut (EF-33)
 * - $currentPath (string, optionnel) : chemin actif pour marquer le lien
 * - $user (array|null, optionnel) : ['name', 'role', 'is_coordinator', 'unread_notifications']
 * - $flashes (list<array{type: string, message: string}>, optionnel)
 * - $csrfToken (string, optionnel) : jeton CSRF pour la déconnexion
 */

$appTitle = (string) ($title ?? 'Tableau de bord');
$institution ??= \App\Models\Setting::institution();
$siteName = $institution['name'];
$contactLine = \App\Models\Setting::contactLine($institution);
$activePath = (string) ($currentPath ?? (parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH) ?: '/'));
$currentUser = is_array($user ?? null) ? $user : null;
$role = strtoupper((string) ($currentUser['role'] ?? ''));
$isCoordinator = !empty($currentUser['is_coordinator']);
$flashMessages = is_array($flashes ?? null) ? $flashes : [];
$unreadCount = max(0, (int) ($currentUser['unread_notifications'] ?? 0));

/**
 * Construction des liens du menu selon le rôle (matrice SRS section 3).
 *
 * @return list<array{section: string, items: list<array{label: string, href: string, badge?: int}>}>
 */
$menuSections = [];

if ($role === 'ADMIN') {
    $menuSections = [
        [
            'section' => 'Pilotage',
            'items' => [
                ['label' => 'Tableau de bord', 'href' => '/'],
                ['label' => 'Tâches', 'href' => '/tasks'],
                ['label' => 'Notifications', 'href' => '/notifications', 'badge' => $unreadCount],
                ['label' => 'Rapports', 'href' => '/reports'],
            ],
        ],
        [
            'section' => 'Personnel',
            'items' => [
                ['label' => 'Départements', 'href' => '/departments'],
                ['label' => 'Dossiers du personnel', 'href' => '/staff'],
                ['label' => 'Présences', 'href' => '/attendance'],
                ['label' => 'Congés', 'href' => '/leaves'],
            ],
        ],
        [
            'section' => 'Pédagogie',
            'items' => [
                ['label' => 'Matières', 'href' => '/subjects'],
                ['label' => 'Affectations', 'href' => '/assignments'],
                ['label' => 'Emplois du temps', 'href' => '/timetables'],
                ['label' => 'Plans de cours', 'href' => '/lesson-plans'],
            ],
        ],
        [
            'section' => 'Administration',
            'items' => [
                ['label' => 'Comptes et rôles', 'href' => '/users'],
                ['label' => 'Paramètres', 'href' => '/settings'],
                ['label' => 'Journal d’audit', 'href' => '/audit'],
            ],
        ],
    ];
} elseif ($role === 'ADMINISTRATIF') {
    $menuSections = [
        [
            'section' => 'Pilotage',
            'items' => [
                ['label' => 'Tableau de bord', 'href' => '/'],
                ['label' => 'Tâches', 'href' => '/tasks'],
                ['label' => 'Notifications', 'href' => '/notifications', 'badge' => $unreadCount],
                ['label' => 'Rapports administratifs', 'href' => '/reports'],
            ],
        ],
        [
            'section' => 'Personnel',
            'items' => [
                ['label' => 'Départements', 'href' => '/departments'],
                ['label' => 'Dossiers du personnel', 'href' => '/staff'],
                ['label' => 'Présences', 'href' => '/attendance'],
                ['label' => 'Congés', 'href' => '/leaves'],
            ],
        ],
        [
            'section' => 'Consultation pédagogique',
            'items' => [
                ['label' => 'Matières', 'href' => '/subjects'],
                ['label' => 'Affectations', 'href' => '/assignments'],
                ['label' => 'Emplois du temps', 'href' => '/timetables'],
            ],
        ],
    ];
} elseif ($role === 'PEDAGOGIQUE' && $isCoordinator) {
    $menuSections = [
        [
            'section' => 'Pilotage pédagogique',
            'items' => [
                ['label' => 'Tableau de bord', 'href' => '/'],
                ['label' => 'Tâches du département', 'href' => '/tasks'],
                ['label' => 'Notifications', 'href' => '/notifications', 'badge' => $unreadCount],
                ['label' => 'Rapports pédagogiques', 'href' => '/reports'],
            ],
        ],
        [
            'section' => 'Coordination',
            'items' => [
                ['label' => 'Départements', 'href' => '/departments'],
                ['label' => 'Matières', 'href' => '/subjects'],
                ['label' => 'Affectations', 'href' => '/assignments'],
                ['label' => 'Emplois du temps', 'href' => '/timetables'],
                ['label' => 'Validation plans de cours', 'href' => '/lesson-plans'],
            ],
        ],
        [
            'section' => 'Mon espace',
            'items' => [
                ['label' => 'Mon dossier', 'href' => '/staff'],
                ['label' => 'Mes présences', 'href' => '/attendance'],
                ['label' => 'Mes congés', 'href' => '/leaves'],
            ],
        ],
    ];
} elseif ($role === 'PEDAGOGIQUE') {
    $menuSections = [
        [
            'section' => 'Mon espace',
            'items' => [
                ['label' => 'Tableau de bord', 'href' => '/'],
                ['label' => 'Mon emploi du temps', 'href' => '/timetables'],
                ['label' => 'Mes plans de cours', 'href' => '/lesson-plans'],
                ['label' => 'Mes tâches', 'href' => '/tasks'],
                ['label' => 'Notifications', 'href' => '/notifications', 'badge' => $unreadCount],
            ],
        ],
        [
            'section' => 'Informations',
            'items' => [
                ['label' => 'Départements', 'href' => '/departments'],
                ['label' => 'Matières', 'href' => '/subjects'],
                ['label' => 'Affectations', 'href' => '/assignments'],
                ['label' => 'Mon dossier', 'href' => '/staff'],
                ['label' => 'Mes présences', 'href' => '/attendance'],
                ['label' => 'Mes congés', 'href' => '/leaves'],
            ],
        ],
    ];
} else {
    // Mode socle / visiteur avant authentification (Sprint 0)
    $menuSections = [
        [
            'section' => 'Socle technique',
            'items' => [
                ['label' => 'Accueil', 'href' => '/'],
                ['label' => 'État du système (/health)', 'href' => '/health'],
                ['label' => 'Connexion', 'href' => '/login'],
            ],
        ],
    ];
}

$roleLabel = match (true) {
    $role === 'ADMIN' => 'Administrateur',
    $role === 'ADMINISTRATIF' => 'Personnel administratif',
    $role === 'PEDAGOGIQUE' && $isCoordinator => 'Coordinateur pédagogique',
    $role === 'PEDAGOGIQUE' => 'Personnel pédagogique',
    default => 'Mode socle',
};
?>
<!doctype html>
<html lang="fr">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= e($appTitle) ?> — <?= e($siteName) ?></title>
  <link rel="stylesheet" href="/assets/css/style.css">
</head>
<body>
  <div class="app-shell">
    <!-- Case à cocher CSS : ouvre / ferme le menu mobile sans JavaScript -->
    <input type="checkbox" id="nav-toggle" class="nav-toggle-input" aria-label="Basculer le menu de navigation">

    <header class="mobile-header">
      <a href="/" class="mobile-brand"><?= e($siteName) ?></a>
      <label for="nav-toggle" class="nav-toggle-btn">
        <span class="nav-toggle-icon" aria-hidden="true">
          <span></span>
          <span></span>
          <span></span>
        </span>
        <span>Menu</span>
        <?php if ($unreadCount > 0): ?>
          <span class="nav-count"><?= e($unreadCount) ?><span class="sr-only"> notification(s) non lue(s)</span></span>
        <?php endif; ?>
      </label>
    </header>

    <aside class="sidebar" aria-label="Navigation principale">
      <div class="sidebar-brand">
        <a href="/" class="sidebar-brand-title"><?= e($siteName) ?></a>
        <label for="nav-toggle" class="sidebar-close" aria-label="Fermer le menu">&times;</label>
      </div>

      <nav class="sidebar-nav">
        <?php foreach ($menuSections as $section): ?>
          <p class="nav-section-label"><?= e($section['section']) ?></p>
          <ul class="nav-list">
            <?php foreach ($section['items'] as $item): ?>
              <?php
              $isCurrent = $item['href'] === '/'
                  ? $activePath === '/'
                  : str_starts_with($activePath, $item['href']);
              ?>
              <li>
                <a
                  href="<?= e($item['href']) ?>"
                  class="nav-link<?= $isCurrent ? ' is-active' : '' ?>"
                  <?= $isCurrent ? 'aria-current="page"' : '' ?>
                >
                  <span><?= e($item['label']) ?></span>
                  <?php if (isset($item['badge']) && $item['badge'] > 0): ?>
                    <span class="nav-count"><?= e($item['badge']) ?><span class="sr-only"> non lue(s)</span></span>
                  <?php endif; ?>
                </a>
              </li>
            <?php endforeach; ?>
          </ul>
        <?php endforeach; ?>
      </nav>

      <div class="sidebar-footer">
        <div>
          <p class="sidebar-user-name"><?= e($currentUser['name'] ?? 'Session non connectée') ?></p>
          <p class="sidebar-user-role"><?= e($roleLabel) ?></p>
        </div>

        <?php if ($currentUser !== null): ?>
          <div class="sidebar-actions">
            <a href="/profile" class="sidebar-action-link">Mon profil</a>
            <a href="/presentation" class="sidebar-action-link">Présentation</a>
            <form method="post" action="/logout">
              <?php if (!empty($csrfToken)): ?>
                <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
              <?php endif; ?>
              <button type="submit" class="sidebar-logout-btn">Déconnexion</button>
            </form>
          </div>
        <?php endif; ?>
      </div>
    </aside>

    <label for="nav-toggle" class="sidebar-backdrop" aria-hidden="true"></label>

    <div class="main-area">
      <div class="page-topbar">
        <div class="page-title-block">
          <p class="page-breadcrumb"><?= e($siteName) ?> · <?= e($roleLabel) ?></p>
          <h1 class="page-title"><?= e($appTitle) ?></h1>
        </div>
        <?php if (!empty($pageActions)): ?>
          <div class="page-actions"><?= $pageActions ?></div>
        <?php endif; ?>
      </div>

      <main class="page-content">
        <?php if ($flashMessages !== []): ?>
          <div class="flash-stack" role="status" aria-live="polite">
            <?php foreach ($flashMessages as $flash): ?>
              <?php
              $flashType = in_array($flash['type'], ['success', 'error', 'warning', 'info'], true)
                  ? $flash['type']
                  : 'info';
              ?>
              <div class="alert alert-<?= e($flashType) ?>">
                <?= e($flash['message']) ?>
              </div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>

        <?= $content ?>
      </main>

      <footer class="page-footer">
        <?= e($siteName) ?><?php if ($contactLine !== ''): ?> · <?= e($contactLine) ?><?php endif; ?>
      </footer>
    </div>
  </div>
</body>
</html>
