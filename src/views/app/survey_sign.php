<?php
/** Printable counter sign (US Letter / A4). Headline and subline can be edited live before printing. */
$b = App\Auth::business();
$accent = safe_color($s['theme_color'] ?: $b['brand_color']);
?>
<form class="signbar no-print" method="get" action="<?= url('app/surveys/' . $s['id'] . '/sign') ?>">
  <?php if (!config('app.pretty_urls', true)): ?><input type="hidden" name="r" value="app/surveys/<?= (int)$s['id'] ?>/sign"><?php endif; ?>
  <input type="hidden" name="src" value="<?= e($src) ?>">
  <input class="input" name="headline" value="<?= e($headline) ?>" maxlength="80" aria-label="Headline">
  <input class="input" name="sub" value="<?= e($sub) ?>" maxlength="140" aria-label="Subline">
  <button class="btn btn--ghost btn--sm">Update</button>
</form>
<div class="sign" style="--accent:<?= e($accent) ?>">
  <div class="sign__brand">
    <?php if ($b['logo_path']): ?><img src="<?= e(upload_url($b['logo_path'])) ?>" alt=""><?php endif; ?>
    <span><?= e($b['name']) ?></span>
  </div>
  <h1 class="sign__headline"><?= e($headline) ?></h1>
  <p class="sign__sub"><?= e($sub) ?></p>
  <div class="sign__qr"><?= $qr ?></div>
  <div class="sign__faces" aria-hidden="true">😠 🙁 😐 🙂 😍</div>
  <p class="sign__url"><?= e(preg_replace('#^https?://#', '', $link)) ?></p>
  <?php if ($src): ?><p class="sign__tag"><?= e($src) ?></p><?php endif; ?>
</div>
