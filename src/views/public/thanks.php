<?php
/** Thank-you screen with review routing (everyone may review — happy customers get the spotlight). */
$delay = (int)($s['kiosk_reset'] ?? 8);
?>
<?php if ($kiosk): ?><meta http-equiv="refresh" content="<?= $delay ?>;url=<?= e($restartUrl) ?>"><?php endif; ?>
<?php if (!$kiosk && !$preview && $s['redirect_url']): ?><meta http-equiv="refresh" content="6;url=<?= e($s['redirect_url']) ?>"><?php endif; ?>
<main class="sform-wrap">
  <div class="sform thanks">
    <div class="thanks__check"><?= icon('check') ?></div>
    <h1><?= e($s['thank_you_title'] ?: 'Thank you!') ?></h1>
    <?php if ($s['thank_you_message']): ?><p class="muted"><?= nl2br(e($s['thank_you_message'])) ?></p><?php endif; ?>

    <?php if ($reviewUrl && !$kiosk): ?>
      <?php if ($happy): ?>
        <div class="review-cta">
          <p><strong>Would you share that with others?</strong><br><span class="muted">A public review helps a small business like <?= e($b['name']) ?> more than you know.</span></p>
          <?php if ($quote): ?>
            <button type="button" class="btn btn--ghost btn--sm" data-copy="<?= e($quote) ?>"><?= icon('copy') ?> Copy my comment</button>
          <?php endif; ?>
          <a class="btn btn--brand btn--lg" href="<?= e($reviewUrl) ?>" target="_blank" rel="noopener"><?= icon('star') ?> Leave a public review</a>
        </div>
      <?php else: ?>
        <p class="small muted">Want to share your experience publicly? <a href="<?= e($reviewUrl) ?>" target="_blank" rel="noopener">Leave a review</a>.</p>
      <?php endif; ?>
    <?php endif; ?>

    <?php if ($kiosk): ?>
      <p class="muted small">Resetting for the next guest in <span data-countdown="<?= $delay ?>"><?= $delay ?></span>s…</p>
      <a class="btn btn--ghost" href="<?= e($restartUrl) ?>">Start over</a>
    <?php elseif ($preview): ?>
      <a class="btn btn--ghost" href="javascript:history.back()">Back to preview</a>
    <?php elseif ($s['redirect_url']): ?>
      <p class="muted small">Taking you back in a moment… <a href="<?= e($s['redirect_url']) ?>">Continue</a></p>
    <?php endif; ?>
  </div>
</main>
