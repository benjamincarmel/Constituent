<?php
/** Survey builder. Questions are edited by assets/js/builder.js and posted as JSON. */
$builderData = array_map(fn($q) => [
    'id' => (int)$q['id'], 'type' => $q['type'], 'label' => $q['label'], 'help' => (string)$q['help_text'],
    'required' => (bool)$q['required'], 'options' => $q['options'],
    'show_min' => $q['show_min'] !== null ? (int)$q['show_min'] : null, 'show_max' => $q['show_max'] !== null ? (int)$q['show_max'] : null,
], $questions);
$typeData = [];
foreach ($types as $k => $t) $typeData[$k] = $t + ['bands' => App\QuestionTypes::bands($k)];
$b = App\Auth::business();
?>
<form method="post" action="<?= url('app/surveys/' . $s['id'] . '/edit') ?>" id="survey-form">
  <?= csrf_field() ?>
  <input type="hidden" name="questions_json" id="questions_json">
  <div class="page-head page-head--sticky">
    <div>
      <a class="back" href="<?= url('app/surveys') ?>"><?= icon('back', 'i i--sm') ?> Surveys</a>
      <h1 class="row"><?= e($s['title']) ?> <span class="pill pill--<?= e($s['status']) ?>"><?= e(ucfirst($s['status'])) ?></span></h1>
    </div>
    <div class="row">
      <a class="btn btn--ghost" href="<?= url('s/' . $s['slug'], ['preview' => 1]) ?>" target="_blank"><?= icon('eye') ?> Preview</a>
      <a class="btn btn--ghost" href="<?= url('app/surveys/' . $s['id'] . '/share') ?>"><?= icon('link') ?> Share</a>
      <button class="btn btn--primary"><?= icon('check') ?> Save</button>
    </div>
  </div>

  <div class="builder-layout">
    <div class="stack">
      <div class="lint" id="lint" aria-live="polite"></div>
      <div id="builder" class="builder"
           data-questions="<?= ja($builderData) ?>"
           data-types="<?= ja($typeData) ?>"></div>
      <div class="card card--inset palette">
        <p class="small muted">Add a question</p>
        <div class="palette__grid">
          <?php foreach ($types as $k => $t): ?>
            <button type="button" class="palette__btn" data-add="<?= e($k) ?>"><?= icon($t['icon']) ?><span><?= e($t['label']) ?></span></button>
          <?php endforeach; ?>
        </div>
      </div>
    </div>

    <aside class="stack">
      <div class="card stack">
        <h3>Basics</h3>
        <label class="field"><span>Name</span><input class="input" name="title" value="<?= e($s['title']) ?>" maxlength="190" required></label>
        <label class="field"><span>Intro text <small class="muted">(optional)</small></span>
          <textarea class="input" name="description" rows="2" placeholder="Thanks for visiting! Two quick questions."><?= e($s['description']) ?></textarea></label>
        <div class="field"><span>Status</span>
          <div class="seg">
            <?php foreach (['draft' => 'Draft', 'live' => 'Live', 'closed' => 'Closed'] as $k => $l): ?>
              <label><input type="radio" name="status" value="<?= $k ?>" <?= $s['status'] === $k ? 'checked' : '' ?>><span><?= $l ?></span></label>
            <?php endforeach; ?>
          </div>
        </div>
        <div class="field"><span>Layout</span>
          <div class="seg">
            <label><input type="radio" name="mode" value="steps" <?= $s['mode'] === 'steps' ? 'checked' : '' ?>><span>One at a time</span></label>
            <label><input type="radio" name="mode" value="classic" <?= $s['mode'] === 'classic' ? 'checked' : '' ?>><span>Single page</span></label>
          </div>
        </div>
        <label class="field"><span>Accent colour</span>
          <span class="row"><input type="color" name="theme_color" value="<?= e(safe_color($s['theme_color'] ?: $b['brand_color'])) ?>"><small class="muted">Defaults to your brand colour.</small></span></label>
      </div>

      <div class="card stack">
        <h3>Follow-up & contact</h3>
        <label class="field"><span>Ask for contact details</span>
          <select class="input" name="collect_contact">
            <option value="off" <?= $s['collect_contact'] === 'off' ? 'selected' : '' ?>>Never (fully anonymous)</option>
            <option value="optional" <?= $s['collect_contact'] === 'optional' ? 'selected' : '' ?>>Optional — only if they want a reply</option>
            <option value="required" <?= $s['collect_contact'] === 'required' ? 'selected' : '' ?>>Required</option>
          </select>
          <small class="help">Customers always see “Would you like someone to reach out?”. Known customers (?email= in your link) are never asked.</small>
        </label>
        <label class="check"><input type="checkbox" name="ask_testimonial" value="1" <?= $s['ask_testimonial'] ? 'checked' : '' ?>><span>Ask happy customers for permission to quote them</span></label>
      </div>

      <div class="card stack">
        <h3>Public reviews</h3>
        <label class="check"><input type="checkbox" name="review_routing" value="1" <?= $s['review_routing'] ? 'checked' : '' ?>><span>Invite customers to review you publicly after submitting</span></label>
        <label class="field"><span>Review link</span><input class="input" name="review_url" value="<?= e($s['review_url'] ?: $b['review_url']) ?>" placeholder="https://g.page/r/…/review"></label>
        <small class="help">Happy customers get a prominent button; everyone else still sees a small link, which keeps you within Google’s review-gating rules.</small>
      </div>

      <div class="card stack">
        <h3>After submitting</h3>
        <label class="field"><span>Thank-you headline</span><input class="input" name="thank_you_title" value="<?= e($s['thank_you_title']) ?>" maxlength="190"></label>
        <label class="field"><span>Message</span><textarea class="input" name="thank_you_message" rows="2"><?= e($s['thank_you_message']) ?></textarea></label>
        <label class="field"><span>Redirect to <small class="muted">(optional)</small></span><input class="input" name="redirect_url" value="<?= e($s['redirect_url']) ?>" placeholder="https://yourshop.com"></label>
        <label class="field"><span>Kiosk reset after (seconds)</span><input class="input" type="number" name="kiosk_reset" min="3" max="120" value="<?= (int)$s['kiosk_reset'] ?>"></label>
      </div>
    </aside>
  </div>
</form>
<script src="<?= asset('js/builder.js') ?>"></script>
