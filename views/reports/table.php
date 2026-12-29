<?php

declare(strict_types=1);

/**
 * Tableau d'un rapport, commun à l'écran et à la version imprimable (EF-32).
 */
$cell = static fn (int $i): string => $report['columns'][$i]['numeric'] ? ' class="text-right tabular-nums"' : '';
?>
<table class="data-table">
  <thead>
    <tr>
      <?php foreach ($report['columns'] as $i => $column): ?>
        <th scope="col"<?= $cell($i) ?>><?= e($column['label']) ?></th>
      <?php endforeach; ?>
    </tr>
  </thead>
  <tbody>
    <?php if ($report['rows'] === []): ?>
      <tr><td colspan="<?= e(count($report['columns'])) ?>">Aucune donnée pour ces filtres.</td></tr>
    <?php endif; ?>
    <?php foreach ($report['rows'] as $row): ?>
      <tr>
        <?php foreach ($row as $i => $value): ?>
          <td<?= $cell($i) ?>><?= e($value) ?></td>
        <?php endforeach; ?>
      </tr>
    <?php endforeach; ?>
  </tbody>
  <?php if ($report['totals'] !== null): ?>
    <tfoot>
      <tr>
        <?php foreach ($report['totals'] as $i => $value): ?>
          <td<?= $cell($i) ?>><?= e($value) ?></td>
        <?php endforeach; ?>
      </tr>
    </tfoot>
  <?php endif; ?>
</table>
