<?php
/**
 * KPI tile. Expects: $label, $value (string), optional $unit, $delta (number|null),
 * $deltaUnit ('%'|' pts'), $spark (array of numbers), $hint, $invert (true when down is good).
 */
$delta = $delta ?? null;
$invert = $invert ?? false;
$up = $delta !== null && $delta > 0;
$good = $delta === null || $delta == 0 ? null : ($invert ? !$up : $up);
?>
<div class="kpi">
  <div class="kpi__label"><?= e($label) ?><?php if (!empty($hint)): ?> <span class="tip" data-tip="<?= e($hint) ?>">?</span><?php endif; ?></div>
  <div class="kpi__value"><?= e($value) ?><?php if (!empty($unit)): ?><small><?= e($unit) ?></small><?php endif; ?></div>
  <div class="kpi__foot">
    <?php if ($delta !== null): ?>
      <span class="delta <?= $good === null ? '' : ($good ? 'delta--good' : 'delta--bad') ?>">
        <?= $delta > 0 ? '▲' : ($delta < 0 ? '▼' : '•') ?> <?= e(($delta > 0 ? '+' : '') . $delta . ($deltaUnit ?? '')) ?>
      </span>
      <span class="muted small">vs prior</span>
    <?php else: ?>
      <span class="muted small">&nbsp;</span>
    <?php endif; ?>
    <?php if (!empty($spark) && array_filter($spark, fn($v) => $v !== null)): ?>
      <span class="spark" data-chart="<?= ja(['type' => 'spark', 'values' => array_values($spark)]) ?>"></span>
    <?php endif; ?>
  </div>
</div>
