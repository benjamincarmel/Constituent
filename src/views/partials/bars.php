<?php
/**
 * Horizontal bar list (e.g. feedback by source). Expects $items with keys
 * name, count, rating, sentiment, negative_pct. Optional $empty text.
 */
$max = max(1, ...array_map(fn($i) => $i['count'], $items ?: [['count' => 1]]));
?>
<?php if (!$items): ?>
  <p class="empty-sm muted"><?= e($empty ?? 'No data yet.') ?></p>
<?php else: ?>
  <div class="bars">
    <?php foreach ($items as $i): ?>
      <div class="bars__row">
        <div class="bars__label" title="<?= e($i['name']) ?>"><?= e($i['name']) ?></div>
        <div class="bars__track"><span style="width:<?= max(3, round($i['count'] / $max * 100)) ?>%"></span></div>
        <div class="bars__val">
          <strong><?= number($i['count']) ?></strong>
          <?php if ($i['sentiment'] !== null): ?>
            <span class="mini-sent" title="Sentiment index (0–100)" style="--v:<?= (int)$i['sentiment'] ?>"><?= (int)$i['sentiment'] ?></span>
          <?php endif; ?>
        </div>
      </div>
    <?php endforeach; ?>
  </div>
<?php endif; ?>
