<?php

declare(strict_types=1);

/**
 * Bandeau d'accueil illustré. L'image est décorative : masquée sur téléphone et à l'impression.
 *
 * Variables attendues : $heading, $text et $image (nom de fichier dans public/assets/images).
 */
?>
<section class="banner no-print">
  <div class="banner-text">
    <h2 class="banner-title"><?= e($heading) ?></h2>
    <p><?= e($text) ?></p>
  </div>
  <img class="banner-image" src="/assets/images/<?= e($image) ?>" alt="" width="240" height="160" loading="lazy">
</section>
