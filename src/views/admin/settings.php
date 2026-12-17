<div class="page-head"><div><h1>Platform settings</h1><p class="muted">White-label branding, access and defaults for every business.</p></div></div>
<form method="post" action="<?= url('admin/settings') ?>" enctype="multipart/form-data" class="settings">
  <?= csrf_field() ?>
  <section class="card setgroup">
    <div class="setgroup__intro"><h3>Branding</h3><p class="muted small">Make the platform yours. Appears in the app, emails and the landing page.</p></div>
    <div class="stack">
      <div class="grid g-2 g-tight">
        <label class="field"><span>Product name</span><input class="input" name="app_name" value="<?= e($s['app_name']) ?>" required></label>
        <label class="field"><span>Tagline</span><input class="input" name="tagline" value="<?= e($s['tagline']) ?>"></label>
      </div>
      <div class="row row--wrap">
        <label class="field"><span>Accent colour</span><input type="color" name="accent_color" value="<?= e(safe_color($s['accent_color'])) ?>"></label>
        <label class="field"><span>Logo <small class="muted">(square, PNG)</small></span><input type="file" name="logo" accept="image/*"></label>
        <?php if ($s['logo_path']): ?><img src="<?= e(upload_url($s['logo_path'])) ?>" alt="" class="thumb"><label class="check"><input type="checkbox" name="remove_logo" value="1"><span>Remove</span></label><?php endif; ?>
      </div>
      <div class="row row--wrap">
        <label class="field"><span>Social preview image <small class="muted">(1200×630)</small></span><input type="file" name="og_image" accept="image/*"></label>
        <img src="<?= e(url('og-image')) ?>" alt="Current social preview" class="thumb thumb--og">
        <?php if ($s['og_image_path']): ?><label class="check"><input type="checkbox" name="remove_og_image" value="1"><span>Use default</span></label><?php endif; ?>
      </div>
      <label class="field"><span>Footer text</span><input class="input" name="footer_text" value="<?= e($s['footer_text']) ?>" placeholder="© Your Company"></label>
    </div>
  </section>

  <section class="card setgroup">
    <div class="setgroup__intro"><h3>Access</h3><p class="muted small">Who can join, and what visitors see.</p></div>
    <div class="stack">
      <label class="check"><input type="checkbox" name="allow_signup" value="1" <?= $s['allow_signup'] === '1' ? 'checked' : '' ?>><span>Allow businesses to request a workspace (you approve each one)</span></label>
      <label class="check"><input type="checkbox" name="landing_enabled" value="1" <?= $s['landing_enabled'] === '1' ? 'checked' : '' ?>><span>Show the marketing landing page at the site root</span></label>
    </div>
  </section>

  <section class="card setgroup">
    <div class="setgroup__intro"><h3>Default limits</h3><p class="muted small">Applied to new businesses. 0 = unlimited. Change per business anytime.</p></div>
    <div class="grid g-3 g-tight">
      <label class="field"><span>Surveys</span><input class="input" type="number" min="0" name="default_max_surveys" value="<?= (int)$s['default_max_surveys'] ?>"></label>
      <label class="field"><span>Responses / month</span><input class="input" type="number" min="0" name="default_max_responses" value="<?= (int)$s['default_max_responses'] ?>"></label>
      <label class="field"><span>Team logins</span><input class="input" type="number" min="0" name="default_max_members" value="<?= (int)$s['default_max_members'] ?>"></label>
    </div>
  </section>

  <section class="card setgroup">
    <div class="setgroup__intro"><h3>Email</h3><p class="muted small">Alerts, replies and password resets use PHP mail(). Configure your host’s mail or an SMTP relay.</p></div>
    <div class="grid g-2 g-tight">
      <label class="field"><span>Send from</span><input class="input" type="email" name="mail_from" value="<?= e($s['mail_from']) ?>" placeholder="feedback@yourdomain.com"></label>
      <label class="field"><span>Support email</span><input class="input" type="email" name="support_email" value="<?= e($s['support_email']) ?>"></label>
    </div>
  </section>

  <section class="card setgroup">
    <div class="setgroup__intro"><h3>Anti-spam</h3><p class="muted small">Forms already use a honeypot, time check and rate limits. Add Cloudflare Turnstile for bot-heavy traffic.</p></div>
    <div class="grid g-2 g-tight">
      <label class="field"><span>Turnstile site key</span><input class="input mono" name="turnstile_site_key" value="<?= e($s['turnstile_site_key']) ?>"></label>
      <label class="field"><span>Turnstile secret</span><input class="input mono" type="password" name="turnstile_secret" value="<?= e($s['turnstile_secret']) ?>" autocomplete="off"></label>
    </div>
  </section>
  <div class="savebar"><button class="btn btn--primary btn--lg"><?= icon('check') ?> Save settings</button></div>
</form>
