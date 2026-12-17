<main class="sform-wrap">
  <div class="sform thanks">
    <div class="thanks__check thanks__check--muted"><?= icon('clock') ?></div>
    <h1><?= !empty($paused) ? 'Taking a short break' : 'This form isn’t accepting feedback' ?></h1>
    <p class="muted"><?= !empty($paused) ? 'We’ve received a lot of feedback this month. Please try again soon.' : 'Thanks for stopping by. Please check back later.' ?></p>
    <?php if (!empty($b['website'])): ?><a class="btn btn--ghost" href="<?= e($b['website']) ?>">Visit <?= e($b['name']) ?></a><?php endif; ?>
  </div>
</main>
