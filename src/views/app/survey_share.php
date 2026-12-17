<?php
/** Sharing kit: link, one-click email/SMS, QR + print sign, embeds, kiosk, metadata tagging, playbook. */
$b = App\Auth::business();
$accent = safe_color($s['theme_color'] ?: $b['brand_color']);
$type = $primary['type'] ?? null;
$scale = [];
if ($type) {
    $t = App\QuestionTypes::TYPES[$type];
    for ($i = $t['min']; $i <= $t['max']; $i++) $scale[] = $i;
}
$display = function (int $v) use ($type) {
    return match ($type) {
        'csat' => App\QuestionTypes::FACES[$v] ?? $v,
        'rating' => str_repeat('★', $v),
        'thumbs' => $v === 2 ? '👍' : '👎',
        default => (string)$v,
    };
};
?>
<div class="page-head">
  <div><a class="back" href="<?= url('app/surveys/' . $s['id'] . '/edit') ?>"><?= icon('back', 'i i--sm') ?> <?= e($s['title']) ?></a>
    <h1>Sharing kit</h1><p class="muted">Ask right after the experience, in the channel your customers already use.</p></div>
  <a class="btn btn--ghost" href="<?= url('s/' . $s['slug'], ['preview' => 1]) ?>" target="_blank"><?= icon('eye') ?> Preview form</a>
</div>

<?php if ($s['status'] !== 'live'): ?>
  <div class="flash flash--info"><?= icon('alert') ?><span>This survey is <strong><?= e($s['status']) ?></strong>, so customers will see a “closed” page.</span>
    <form method="post" action="<?= url('app/surveys/' . $s['id'] . '/status') ?>"><?= csrf_field() ?><input type="hidden" name="status" value="live"><button class="btn btn--primary btn--sm">Set live</button></form></div>
<?php endif; ?>

<section class="grid g-2">
  <div class="card stack">
    <div class="card__head"><div><h3><?= icon('link', 'i i--sm') ?> Survey link</h3><p class="muted small">Works anywhere: receipts, bios, emails, texts.</p></div></div>
    <div class="copy"><input class="input" value="<?= e($link) ?>" readonly><button class="btn btn--primary" data-copy="<?= e($link) ?>"><?= icon('copy') ?> Copy</button></div>
    <div class="copy"><input class="input" value="<?= e($link . (str_contains($link, '?') ? '&' : '?') . 'kiosk=1') ?>" readonly><button class="btn btn--ghost" data-copy="<?= e($link . (str_contains($link, '?') ? '&' : '?') . 'kiosk=1') ?>"><?= icon('tablet') ?> Kiosk</button></div>
    <p class="help">Kiosk mode resets itself <?= (int)$s['kiosk_reset'] ?>s after each response — perfect for a tablet at the counter.</p>
  </div>

  <div class="card stack">
    <div class="card__head"><div><h3><?= icon('qr', 'i i--sm') ?> QR codes & counter signs</h3><p class="muted small">Tag each code with where it lives to compare locations, registers or tables.</p></div></div>
    <div class="qr-maker" data-qr-base="<?= e(url('app/surveys/' . $s['id'] . '/qr.svg')) ?>" data-png-base="<?= e(url('app/surveys/' . $s['id'] . '/qr.png')) ?>" data-sign-base="<?= e(url('app/surveys/' . $s['id'] . '/sign')) ?>">
      <div class="qrbox qrbox--lg"><img data-qr-img src="<?= url('app/surveys/' . $s['id'] . '/qr.svg') ?>" alt="QR code"></div>
      <div class="stack">
        <label class="field"><span>Location tag <small class="muted">(optional)</small></span>
          <input class="input" data-qr-src placeholder="e.g. table-4, register-2, downtown" list="srcs" maxlength="40"></label>
        <datalist id="srcs"><?php foreach ($sources as $src): ?><option value="<?= e($src) ?>"><?php endforeach; ?></datalist>
        <div class="row">
          <a class="btn btn--primary btn--sm" data-qr-sign href="<?= url('app/surveys/' . $s['id'] . '/sign') ?>" target="_blank"><?= icon('printer') ?> Print sign</a>
          <a class="btn btn--ghost btn--sm" data-qr-png href="<?= url('app/surveys/' . $s['id'] . '/qr.png', ['download' => 1]) ?>"><?= icon('download') ?> PNG</a>
          <a class="btn btn--ghost btn--sm" data-qr-svg href="<?= url('app/surveys/' . $s['id'] . '/qr.svg', ['download' => 1]) ?>"><?= icon('download') ?> SVG</a>
        </div>
      </div>
    </div>
  </div>
</section>

<section class="card stack">
  <div class="card__head"><div><h3><?= icon('mail', 'i i--sm') ?> One-click email & SMS</h3>
    <p class="muted small">The first question goes right into your message. One tap records the score instantly — even if they close the page — then opens the form for the “why”.</p></div></div>
  <?php if (!$scale): ?>
    <p class="muted">Add a score question (CSAT, stars, NPS, CES or thumbs) to use one-click links.</p>
  <?php else: ?>
    <div class="grid g-2">
      <div class="stack">
        <label class="field"><span>Merge tags from your email/SMS tool <small class="muted">(optional)</small></span>
          <input class="input mono" data-merge placeholder="email={{email}}&name={{first_name}}&ref={{order_id}}">
          <small class="help">Passing <code>email</code>/<code>name</code> means customers are never asked who they are. Any other key (e.g. <code>staff</code>) becomes a tag.</small></label>
        <div class="email-preview" data-email-preview style="--accent:<?= e($accent) ?>">
          <p><strong><?= e($primary['label']) ?></strong></p>
          <div class="email-preview__scale">
            <?php foreach ($scale as $v): ?><a target="_blank" data-score-link="<?= $v ?>" href="<?= e(App\SurveyController::publicUrl($s, ['score' => $v, 'ch' => 'email'])) ?>"><?= e($display($v)) ?></a><?php endforeach; ?>
          </div>
        </div>
      </div>
      <div class="stack">
        <label class="field"><span>Email HTML — paste into Mailchimp, Square, HubSpot, Gmail…</span>
          <textarea class="input mono code" rows="7" readonly data-email-code></textarea></label>
        <button type="button" class="btn btn--ghost btn--sm" data-copy-from="[data-email-code]"><?= icon('copy') ?> Copy email HTML</button>
        <label class="field"><span>SMS text</span>
          <textarea class="input" rows="2" readonly data-sms-code>Thanks for visiting <?= e($b['name']) ?>! How did we do? <?= e(App\SurveyController::publicUrl($s, ['ch' => 'sms'])) ?></textarea></label>
        <button type="button" class="btn btn--ghost btn--sm" data-copy-from="[data-sms-code]"><?= icon('copy') ?> Copy SMS</button>
      </div>
    </div>
    <script type="application/json" id="share-data"><?= json_encode([
        'link' => App\SurveyController::publicUrl($s), 'question' => $primary['label'], 'business' => $b['name'],
        'scale' => array_map(fn($v) => ['v' => $v, 'label' => $display($v)], $scale), 'accent' => $accent,
    ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) ?></script>
  <?php endif; ?>
</section>

<section class="grid g-2">
  <div class="card stack">
    <div class="card__head"><div><h3><?= icon('code', 'i i--sm') ?> Website widget</h3><p class="muted small">A tiny, dependency-free button that opens your survey. Loads async — zero impact on page speed.</p></div></div>
    <?php $widget = '<script src="' . base_url() . '/assets/js/widget.js" data-survey="' . $link . '" data-label="Feedback" data-color="' . $accent . '" async></script>'; ?>
    <textarea class="input mono code" rows="3" readonly><?= e($widget) ?></textarea>
    <button type="button" class="btn btn--ghost btn--sm" data-copy="<?= e($widget) ?>"><?= icon('copy') ?> Copy widget code</button>
  </div>
  <div class="card stack">
    <div class="card__head"><div><h3><?= icon('grid', 'i i--sm') ?> Inline embed</h3><p class="muted small">Place the form directly inside a page, e.g. your order-confirmation screen.</p></div></div>
    <?php $iframe = '<iframe src="' . App\SurveyController::publicUrl($s, ['embed' => 1]) . '" style="width:100%;max-width:560px;height:620px;border:0;border-radius:16px" loading="lazy" title="Feedback"></iframe>'; ?>
    <textarea class="input mono code" rows="3" readonly><?= e($iframe) ?></textarea>
    <button type="button" class="btn btn--ghost btn--sm" data-copy="<?= e($iframe) ?>"><?= icon('copy') ?> Copy embed code</button>
  </div>
</section>

<section class="grid g-2">
  <div class="card">
    <div class="card__head"><div><h3><?= icon('tag', 'i i--sm') ?> Know who and what — without asking</h3><p class="muted small">Add any of these to a link. They’re saved with the response and broken down in Insights.</p></div></div>
    <table class="table table--compact">
      <tr><td><code>src=table-4</code></td><td class="muted">Source / location tag</td></tr>
      <tr><td><code>ref=ORDER-123</code></td><td class="muted">Order, visit or ticket id</td></tr>
      <tr><td><code>email=…&amp;name=…</code></td><td class="muted">Known customer — skips contact questions</td></tr>
      <tr><td><code>staff=alex</code></td><td class="muted">Any custom key → “By staff” leaderboard</td></tr>
      <tr><td><code>location=downtown</code></td><td class="muted">Compare branches</td></tr>
      <tr><td><code>score=5</code></td><td class="muted">Pre-answers the first question</td></tr>
    </table>
  </div>
  <div class="card">
    <div class="card__head"><div><h3><?= icon('clock', 'i i--sm') ?> When & where to ask</h3><p class="muted small">Feedback is most accurate while the experience is fresh.</p></div></div>
    <table class="table table--compact">
      <thead><tr><th>Business</th><th>Channel</th><th>Timing</th></tr></thead>
      <tr><td>Retail & cafés</td><td>QR on receipt or counter</td><td>At checkout</td></tr>
      <tr><td>Home, auto, salon</td><td>Text message</td><td>1–2 h after the job</td></tr>
      <tr><td>E-commerce</td><td>Email or SMS</td><td>3–5 days after delivery</td></tr>
      <tr><td>B2B & agencies</td><td>Email</td><td>After milestones, quarterly</td></tr>
    </table>
  </div>
</section>
