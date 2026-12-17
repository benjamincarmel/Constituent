<?php /* Flash messages set with flash('success'|'error'|'info', '…'). */ ?>
<?php foreach (flashes() as $f): ?>
  <div class="flash flash--<?= e($f['type']) ?>" role="status">
    <?= icon($f['type'] === 'error' ? 'alert' : ($f['type'] === 'success' ? 'check' : 'sparkle')) ?>
    <span><?= e($f['message']) ?></span>
    <button type="button" class="flash__x" data-dismiss aria-label="Dismiss"><?= icon('x') ?></button>
  </div>
<?php endforeach; ?>
