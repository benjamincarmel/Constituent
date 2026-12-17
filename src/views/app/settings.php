<?php /** Business workspace settings (owner only). */
$tzs = DateTimeZone::listIdentifiers(); ?>
<div class="page-head"><div><h1>Settings</h1><p class="muted">Your brand, alerts and integrations.</p></div></div>
<form method="post" action="<?= url('app/settings') ?>" enctype="multipart/form-data" class="settings">
  <?= csrf_field() ?>
  <section class="card setgroup">
    <div class="setgroup__intro"><h3>Brand</h3><p class="muted small">Shown on your feedback forms, counter signs and public wall.</p></div>
    <div class="stack">
      <div class="grid g-2 g-tight">
        <label class="field"><span>Business name</span><input class="input" name="name" value="<?= e($b['name']) ?>" required></label>
        <label class="field"><span>Industry</span><input class="input" name="industry" value="<?= e($b['industry']) ?>" placeholder="Café, salon, auto repair…"></label>
        <label class="field"><span>Website</span><input class="input" name="website" value="<?= e($b['website']) ?>" placeholder="https://"></label>
        <label class="field"><span>Timezone</span><select class="input" name="timezone"><?php foreach ($tzs as $tz): ?><option <?= $b['timezone'] === $tz ? 'selected' : '' ?>><?= e($tz) ?></option><?php endforeach; ?></select></label>
      </div>
      <div class="row row--wrap">
        <div class="logo-edit">
          <?php if ($b['logo_path']): ?><img src="<?= e(upload_url($b['logo_path'])) ?>" alt="Logo"><?php else: ?><span class="workspace__logo workspace__logo--initials" style="--c:<?= e($b['brand_color']) ?>"><?= e(initials($b['name'])) ?></span><?php endif; ?>
        </div>
        <label class="field"><span>Logo</span><input type="file" name="logo" accept="image/png,image/jpeg,image/webp,image/gif"></label>
        <?php if ($b['logo_path']): ?><label class="check"><input type="checkbox" name="remove_logo" value="1"><span>Remove logo</span></label><?php endif; ?>
        <label class="field"><span>Brand colour</span><input type="color" name="brand_color" value="<?= e(safe_color($b['brand_color'])) ?>"></label>
      </div>
    </div>
  </section>

  <section class="card setgroup">
    <div class="setgroup__intro"><h3>Reviews & wall</h3><p class="muted small">Invite happy customers to review you publicly.</p></div>
    <div class="stack" id="wall">
      <label class="field"><span>Default review link</span><input class="input" name="review_url" value="<?= e($b['review_url']) ?>" placeholder="https://g.page/r/…/review"><small class="help">Google, Yelp, Trustpilot, Facebook… Used by new surveys.</small></label>
      <label class="check"><input type="checkbox" name="wall_enabled" value="1" <?= $b['wall_enabled'] ? 'checked' : '' ?>><span>Public testimonial wall at <code><?= e(url('wall/' . $b['slug'])) ?></code></span></label>
    </div>
  </section>

  <section class="card setgroup">
    <div class="setgroup__intro"><h3>“Save the customer” alerts</h3><p class="muted small">Instant notice when someone has a bad experience, so you can respond within 24 hours.</p></div>
    <div class="stack">
      <label class="check"><input type="checkbox" name="alerts_enabled" value="1" <?= $b['alerts_enabled'] ? 'checked' : '' ?>><span>Send alerts for low scores and negative sentiment</span></label>
      <div class="grid g-3 g-tight">
        <label class="field"><span>Alert email</span><input class="input" type="email" name="alert_email" value="<?= e($b['alert_email']) ?>"></label>
        <label class="field"><span>Rating at or below</span><select class="input" name="alert_rating"><?php for ($i = 1; $i <= 5; $i++): ?><option value="<?= $i ?>" <?= (int)$b['alert_rating'] === $i ? 'selected' : '' ?>><?= $i ?> / 5</option><?php endfor; ?></select></label>
        <label class="field"><span>NPS at or below</span><select class="input" name="alert_threshold"><?php for ($i = 0; $i <= 10; $i++): ?><option value="<?= $i ?>" <?= (int)$b['alert_threshold'] === $i ? 'selected' : '' ?>><?= $i ?></option><?php endfor; ?></select></label>
      </div>
      <label class="field"><span>Slack incoming webhook <small class="muted">(optional)</small></span><input class="input mono" name="slack_webhook" value="<?= e($b['slack_webhook']) ?>" placeholder="https://hooks.slack.com/services/…"></label>
      <label class="field"><span>Discord webhook <small class="muted">(optional)</small></span><input class="input mono" name="discord_webhook" value="<?= e($b['discord_webhook']) ?>" placeholder="https://discord.com/api/webhooks/…"></label>
      <div><button class="btn btn--ghost btn--sm" form="test-alert"><?= icon('bolt') ?> Send a test alert</button></div>
    </div>
  </section>

  <section class="card setgroup" id="integrations">
    <div class="setgroup__intro"><h3>Webhook</h3><p class="muted small">POSTs every new response as JSON — connect Zapier, Make, Google Sheets or your CRM.</p></div>
    <div class="stack">
      <label class="field"><span>Endpoint URL</span><input class="input mono" name="webhook_url" value="<?= e($b['webhook_url']) ?>" placeholder="https://hooks.zapier.com/…"></label>
      <div class="field"><span>Signing secret</span>
        <div class="copy"><input class="input mono" value="<?= e($b['webhook_secret']) ?>" readonly><button type="button" class="btn btn--icon" data-copy="<?= e($b['webhook_secret']) ?>"><?= icon('copy') ?></button></div>
        <small class="help">Verify <code>X-Constituent-Signature: sha256=HMAC(body, secret)</code>.</small></div>
      <label class="check"><input type="checkbox" name="regenerate_secret" value="1"><span>Generate a new secret</span></label>
    </div>
  </section>

  <div class="savebar"><button class="btn btn--primary btn--lg"><?= icon('check') ?> Save settings</button></div>
</form>
<form id="test-alert" method="post" action="<?= url('app/settings/test-alert') ?>"><?= csrf_field() ?></form>

<section class="card setgroup">
  <div class="setgroup__intro"><h3>Tags</h3><p class="muted small">Organise feedback in the inbox.</p></div>
  <div class="stack">
    <div class="row row--wrap">
      <?php foreach ($tags as $t): ?>
        <span class="tag tag--lg" style="--c:<?= e(safe_color($t['color'])) ?>"><?= e($t['name']) ?> <small><?= (int)$t['uses'] ?></small>
          <form method="post" action="<?= url('app/settings/tags/' . $t['id'] . '/delete') ?>" data-confirm="Delete tag “<?= e($t['name']) ?>”?"><?= csrf_field() ?><button aria-label="Delete tag"><?= icon('x', 'i i--xs') ?></button></form></span>
      <?php endforeach; ?>
    </div>
    <form method="post" action="<?= url('app/settings/tags') ?>" class="row"><?= csrf_field() ?>
      <input class="input" name="name" placeholder="New tag" maxlength="40" required><input type="color" name="color" value="#5f8f6e"><button class="btn btn--ghost"><?= icon('plus') ?> Add</button></form>
  </div>
</section>
