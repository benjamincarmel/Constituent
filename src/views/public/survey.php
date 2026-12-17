<?php
/**
 * Public feedback form. Behaviour lives in assets/js/form.js:
 *  - steps mode shows one question at a time and auto-advances on taps
 *  - questions with data-show-min/max appear only for matching scores
 *  - a ?score= prefill is recorded instantly via the vote endpoint (data-vote-url)
 * Works without JavaScript as a normal single-page form.
 */
$primaryId = $primary ? (int)$primary['id'] : 0;
$knownEmail = $ctx['known_email'] ?? null;
$bands = $primary ? App\QuestionTypes::bands($primary['type']) : null;
$query = array_filter(['preview' => $preview ? 1 : null, 'embed' => $embed ? 1 : null, 'kiosk' => $kiosk ? 1 : null]);
?>
<main class="sform-wrap">
  <form class="sform sform--<?= e($s['mode']) ?>" method="post" action="<?= url('s/' . $s['slug'], $query) ?>" novalidate
        data-mode="<?= e($s['mode']) ?>" data-primary="<?= $primaryId ?>"
        data-happy-min="<?= (int)($bands['happy'][0] ?? 4) ?>"
        data-vote-url="<?= e(url('s/' . $s['slug'] . '/vote', $query)) ?>"
        data-prefill="<?= $prefill !== null && !$rt ? (int)$prefill : '' ?>">
    <input type="hidden" name="_t" value="<?= e($token) ?>">
    <input type="hidden" name="ctx" value="<?= e($ctxPacked) ?>">
    <input type="hidden" name="rt" value="<?= e($rt) ?>" data-rt>
    <?php if ($preview): ?><input type="hidden" name="preview" value="1"><?php endif; ?>
    <div class="hp" aria-hidden="true"><label>Website <input name="website" tabindex="-1" autocomplete="off"></label></div>

    <header class="sform__head">
      <?php if ($b['logo_path']): ?><img class="sform__logo" src="<?= e(upload_url($b['logo_path'])) ?>" alt="<?= e($b['name']) ?>">
      <?php else: ?><span class="sform__mono" style="--c:var(--accent)"><?= e(initials($b['name'])) ?></span><?php endif; ?>
      <span class="sform__biz"><?= e($b['name']) ?></span>
      <?php if ($preview): ?><span class="chip chip--warn">Preview · nothing is saved</span><?php endif; ?>
    </header>
    <div class="progress" aria-hidden="true"><span data-progress></span></div>

    <?php if (!empty($errors['_form'])): ?><div class="flash flash--error"><?= icon('alert') ?><span><?= e($errors['_form']) ?></span></div><?php endif; ?>
    <?php if ($s['description']): ?><p class="sform__intro"><?= nl2br(e($s['description'])) ?></p><?php endif; ?>

    <?php foreach ($questions as $i => $q): ?>
      <section class="q q--<?= e($q['type']) ?>" data-step data-qid="<?= (int)$q['id'] ?>"
        <?= $q['show_min'] !== null ? 'data-show-min="' . (int)$q['show_min'] . '"' : '' ?>
        <?= $q['show_max'] !== null ? 'data-show-max="' . (int)$q['show_max'] . '"' : '' ?>
        <?= $q['required'] ? 'data-required' : '' ?>>
        <h2 class="q__label"><?= e($q['label']) ?><?= $q['required'] && $q['type'] !== 'statement' ? '' : '' ?></h2>
        <?php if ($q['help_text']): ?><p class="q__help"><?= e($q['help_text']) ?></p><?php endif; ?>
        <?= App\View::partial('public/_question', ['q' => $q, 'value' => $old[(int)$q['id']] ?? null, 'error' => $errors[(int)$q['id']] ?? null]) ?>
      </section>
    <?php endforeach; ?>

    <section class="q q--final" data-step data-final>
      <?php if ($s['collect_contact'] !== 'off' || $s['ask_testimonial']): ?>
        <h2 class="q__label">Almost done</h2>
      <?php else: ?>
        <h2 class="q__label">Ready to send?</h2>
      <?php endif; ?>

      <?php if ($s['collect_contact'] !== 'off'): ?>
        <label class="toggle-card">
          <input type="checkbox" name="consent_contact" value="1" <?= !empty($old['consent_contact']) || $s['collect_contact'] === 'required' ? 'checked' : '' ?> data-followup>
          <span><strong>Would you like someone from our team to reach out?</strong>
            <small><?= $knownEmail ? 'We’ll reply to ' . e($knownEmail) . '.' : 'Leave your details and we’ll get back to you.' ?></small></span>
        </label>
        <?php if (!$knownEmail): ?>
          <div class="contact" data-contact <?= $s['collect_contact'] === 'required' ? 'data-always' : '' ?>>
            <div class="contact__grid">
              <label class="field"><span>Name</span><input class="input" name="name" value="<?= e($old['name'] ?? ($ctx['known_name'] ?? '')) ?>" autocomplete="name"></label>
              <label class="field"><span>Email<?= $s['collect_contact'] === 'required' ? '' : ' <small>(or phone)</small>' ?></span><input class="input" type="email" name="email" value="<?= e($old['email'] ?? '') ?>" autocomplete="email" <?= $s['collect_contact'] === 'required' ? 'required' : '' ?>></label>
              <label class="field"><span>Phone <small>(optional)</small></span><input class="input" type="tel" name="phone" value="<?= e($old['phone'] ?? '') ?>" autocomplete="tel"></label>
            </div>
            <?php if (!empty($errors['email'])): ?><p class="q__error"><?= e($errors['email']) ?></p><?php endif; ?>
          </div>
        <?php endif; ?>
      <?php endif; ?>

      <?php if ($s['ask_testimonial']): ?>
        <label class="toggle-card" data-happy-only>
          <input type="checkbox" name="consent_testimonial" value="1" <?= !empty($old['consent_testimonial']) ? 'checked' : '' ?>>
          <span><strong>May we share your comment?</strong><small>We’d only show your first name and last initial.</small></span>
        </label>
      <?php endif; ?>

      <?php if ($turnstile && !$preview): ?>
        <div class="cf-turnstile" data-sitekey="<?= e($turnstile) ?>"></div>
        <script src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer></script>
      <?php endif; ?>
    </section>

    <footer class="sform__nav">
      <button type="button" class="btn btn--ghost" data-back hidden><?= icon('back') ?> Back</button>
      <span class="sform__count muted small" data-count></span>
      <button type="button" class="btn btn--brand" data-next hidden>Next <?= icon('chevron') ?></button>
      <button type="submit" class="btn btn--brand" data-submit>Send feedback</button>
    </footer>
  </form>
</main>
