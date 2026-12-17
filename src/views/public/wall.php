<?php /** Public testimonial wall + "You said, we did". Embeddable with ?embed=1. */ ?>
<main class="wall">
  <?php if (!$embed): ?>
    <header class="wall__head">
      <?php if ($b['logo_path']): ?><img class="sform__logo" src="<?= e(upload_url($b['logo_path'])) ?>" alt=""><?php endif; ?>
      <p class="eyebrow"><?= e($b['name']) ?></p>
      <h1>What our customers say</h1>
      <?php if ($avg && (int)$avg['n'] >= 3): ?>
        <p class="wall__avg"><?= stars((float)$avg['rating']) ?> <strong><?= number_format((float)$avg['rating'], 1) ?></strong> <span class="muted">from <?= number((int)$avg['n']) ?> ratings</span></p>
      <?php endif; ?>
    </header>
  <?php endif; ?>

  <?php if ($updates): ?>
    <section class="wall__updates">
      <h2>You said, we did</h2>
      <ol class="numbered">
        <?php foreach ($updates as $i => $u): ?>
          <li><span class="numbered__n"><?= sprintf('%02d', $i + 1) ?></span><div><strong><?= e($u['title']) ?></strong><?php if ($u['body']): ?><p><?= e($u['body']) ?></p><?php endif; ?><small><?= e(fmt_date($u['created_at'], 'F j, Y', $b['timezone'])) ?></small></div></li>
        <?php endforeach; ?>
      </ol>
    </section>
  <?php endif; ?>

  <section class="wall__grid">
    <?php foreach ($items as $it): ?>
      <figure class="wall__card">
        <?php if ($it['rating'] !== null): ?><?= stars((float)$it['rating']) ?><?php endif; ?>
        <blockquote>“<?= e($it['quote']) ?>”</blockquote>
        <figcaption><span class="avatar avatar--sm"><?= e(initials($it['name'] ?: 'V C')) ?></span><?= e(public_name($it['name'])) ?> <span class="muted">· <?= e(fmt_date($it['created_at'], 'M Y', $b['timezone'])) ?></span></figcaption>
      </figure>
    <?php endforeach; ?>
    <?php if (!$items): ?><p class="muted center">Reviews coming soon.</p><?php endif; ?>
  </section>
</main>
