<?php /** Testimonials + "You said, we did" updates, both shown on the public wall. */
$embed = '<iframe src="' . $wallUrl . '?embed=1" style="width:100%;height:640px;border:0" loading="lazy" title="Customer reviews"></iframe>'; ?>
<div class="page-head">
  <div><h1>Testimonials & updates</h1><p class="muted">Turn happy customers into social proof, and show everyone you’re listening.</p></div>
  <?php if ($b['wall_enabled']): ?><a class="btn btn--ghost" href="<?= e($wallUrl) ?>" target="_blank"><?= icon('external') ?> View public wall</a><?php endif; ?>
</div>

<?php if (!$b['wall_enabled']): ?>
  <div class="flash flash--info"><?= icon('alert') ?><span>Your public wall is turned off. <?= App\Auth::isOwner() ? '<a href="' . url('app/settings') . '#wall">Turn it on in Settings</a>.' : 'Ask the owner to enable it.' ?></span></div>
<?php endif; ?>

<section class="grid g-main">
  <div class="stack">
    <div class="card">
      <div class="card__head"><div><h3>Suggested</h3><p class="muted small">Positive comments from customers who said you may quote them</p></div></div>
      <?php if (!$candidates): ?><p class="empty-sm muted">No suggestions right now.</p><?php endif; ?>
      <div class="quotes">
        <?php foreach ($candidates as $r): ?>
          <div class="quote-card">
            <p>“<?= e(str_limit($r['quote'], 260)) ?>”</p>
            <div class="row row--between">
              <span class="muted small"><?= e(public_name($r['name'])) ?> <?= $r['rating'] !== null ? stars((float)$r['rating']) : '' ?></span>
              <form method="post" action="<?= url('app/inbox/' . $r['id'] . '/update') ?>"><?= csrf_field() ?><input type="hidden" name="toggle" value="featured"><button class="btn btn--primary btn--sm"><?= icon('plus') ?> Feature</button></form>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    </div>
    <div class="card">
      <div class="card__head"><div><h3>On your wall <span class="muted small">(<?= count($featured) ?>)</span></h3></div></div>
      <?php if (!$featured): ?><p class="empty-sm muted">Feature a comment to publish it.</p><?php endif; ?>
      <div class="quotes">
        <?php foreach ($featured as $r): ?>
          <div class="quote-card quote-card--on">
            <p>“<?= e(str_limit($r['quote'], 260)) ?>”</p>
            <div class="row row--between">
              <span class="muted small"><?= e(public_name($r['name'])) ?> · <?= e(fmt_date($r['created_at'], 'M j, Y')) ?></span>
              <form method="post" action="<?= url('app/inbox/' . $r['id'] . '/update') ?>"><?= csrf_field() ?><input type="hidden" name="toggle" value="featured"><button class="btn btn--ghost btn--sm">Remove</button></form>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    </div>
  </div>

  <div class="stack">
    <div class="card stack">
      <div class="card__head"><div><h3><?= icon('megaphone', 'i i--sm') ?> You said, we did</h3><p class="muted small">Tell customers what you changed because of their feedback.</p></div></div>
      <form method="post" action="<?= url('app/updates') ?>" class="stack">
        <?= csrf_field() ?>
        <input class="input" name="title" placeholder="e.g. You asked for oat milk — it’s here!" maxlength="190" required>
        <textarea class="input" name="body" rows="2" placeholder="Optional details"></textarea>
        <button class="btn btn--primary btn--sm">Publish update</button>
      </form>
      <ul class="updates">
        <?php foreach ($updates as $u): ?>
          <li><div><strong><?= e($u['title']) ?></strong><span class="muted small"> · <?= e(fmt_date($u['created_at'], 'M j')) ?></span><?php if ($u['body']): ?><p class="muted small"><?= e($u['body']) ?></p><?php endif; ?></div>
            <form method="post" action="<?= url('app/updates/' . $u['id'] . '/delete') ?>"><?= csrf_field() ?><button class="btn btn--icon btn--sm" aria-label="Delete"><?= icon('x') ?></button></form></li>
        <?php endforeach; ?>
      </ul>
    </div>
    <div class="card stack">
      <h3>Embed your wall</h3>
      <textarea class="input mono code" rows="3" readonly><?= e($embed) ?></textarea>
      <button type="button" class="btn btn--ghost btn--sm" data-copy="<?= e($embed) ?>"><?= icon('copy') ?> Copy embed code</button>
    </div>
  </div>
</section>
