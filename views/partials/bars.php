<?php

declare(strict_types=1);

/**
 * Graphique en barres CSS. Le libellé et la valeur sont écrits : la barre n'est qu'un appui visuel.
 *
 * Variables : $bars (libellé => valeur), $max (valeur d'une barre pleine).
 */
$barMax = (int) ($max ?? 0);
?>
<ul class="bar-chart">
  <?php foreach ($bars as $label => $value): ?>
    <li class="bar-row">
      <span><?= e($label) ?></span>
      <span class="bar-track" aria-hidden="true"><span class="bar-fill" style="width: <?= e(bar_percent((int) $value, $barMax)) ?>%;"></span></span>
      <span class="bar-value"><?= e($value) ?></span>
    </li>
  <?php endforeach; ?>
</ul>
