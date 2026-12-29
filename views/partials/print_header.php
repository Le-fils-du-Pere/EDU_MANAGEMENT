<?php

declare(strict_types=1);

/**
 * En-tête commun des documents imprimables : établissement (EF-33), titre, sous-titre et date d'édition.
 */
use App\Models\Setting;

$institution = Setting::institution();
$contactLine = Setting::contactLine($institution);
?>
<header class="print-header">
  <p class="print-institution"><?= e($institution['name']) ?></p>
  <?php if ($contactLine !== ''): ?><p class="form-hint"><?= e($contactLine) ?></p><?php endif; ?>
  <h1 class="page-title"><?= e($title) ?></h1>
  <?php if ($subtitle !== ''): ?><p><?= e($subtitle) ?></p><?php endif; ?>
  <p class="form-hint">Édité le <?= e(date('d/m/Y à H:i')) ?></p>
</header>
