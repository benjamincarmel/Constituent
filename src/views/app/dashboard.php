<?php
/** Business overview — "voice of customer" at a glance. */
$b = App\Auth::business();
$hour = (int)fmt_date(now(), 'G');
$greet = $hour < 12 ? 'Good morning' : ($hour < 18 ? 'Good afternoon' : 'Good evening');
$first = explode(' ', App\Auth::user()['name'])[0];
$d = fn($a, $b) => ($a === null || $b === null) ? null : $a - $b;
$pctDelta = fn($a, $b) => (!$b) ? null : (int)round(($a - $b) / $b * 100);
?>
<div class="page-head">
  <div>
    <p class="eyebrow"><?= e(fmt_date(now(), 'l, F j')) ?></p>
    <h1><?= e($greet) ?>, <?= e($first) ?></h1>
  </div>
  <?= partial('filters', ['range' => $range, 'sid' => $sid, 'surveys' => $surveys, 'route' => 'app']) ?>
</div>

<?php if (!$hasSurveys || $totalResponses === 0): ?>
  <section class="card onboard">
    <div class="onboard__intro">
      <p class="eyebrow">Get started</p>
      <h2>Hear every customer in three steps.</h2>
      <p class="muted">Short micro-surveys — one score and one “why” — get the most honest answers. Send them right after the visit, while it’s fresh.</p>
    </div>
    <ol class="steps">
      <li class="<?= $hasSurveys ? 'is-done' : '' ?>">
        <span class="steps__n">01</span>
        <div><strong>Listen better</strong><p class="muted">Pick a 2-question template: CSAT, NPS or ease-of-service.</p>
          <a class="btn btn--primary btn--sm" href="<?= url('app/surveys/new') ?>"><?= $hasSurveys ? 'Create another' : 'Create a survey' ?></a></div>
      </li>
      <li class="<?= $shareSurvey && $shareSurvey['status'] === 'live' ? 'is-done' : '' ?>">
        <span class="steps__n">02</span>
        <div><strong>Meet customers where they are</strong><p class="muted">Print a QR counter sign, add one-click stars to emails and texts, or embed it on your site.</p>
          <?php if ($shareSurvey): ?><a class="btn btn--ghost btn--sm" href="<?= url('app/surveys/' . $shareSurvey['id'] . '/share') ?>">Open sharing kit</a><?php endif; ?></div>
      </li>
      <li>
        <span class="steps__n">03</span>
        <div><strong>Close the loop</strong><p class="muted">Get alerts on low scores, reply within 24 hours, and turn fans into public reviews.</p></div>
      </li>
    </ol>
  </section>
<?php endif; ?>

<section class="grid g-4">
  <?= partial('kpi', ['label' => 'Responses', 'value' => number($summary['responses']), 'delta' => $pctDelta($summary['responses'], $prev['responses']), 'deltaUnit' => '%', 'spark' => $trend['count']]) ?>
  <?= partial('kpi', ['label' => 'Sentiment', 'value' => $summary['sentiment_index'] ?? '—', 'unit' => $summary['sentiment_index'] !== null ? '/100' : '', 'delta' => $d($summary['sentiment_index'], $prev['sentiment_index']), 'deltaUnit' => ' pts', 'spark' => $trend['sentiment'], 'hint' => 'Average sentiment of every response, scored automatically from customers’ words and scores. 50 is neutral.']) ?>
  <?= partial('kpi', ['label' => 'Satisfaction (CSAT)', 'value' => $summary['csat'] ?? '—', 'unit' => $summary['csat'] !== null ? '%' : '', 'delta' => $d($summary['csat'], $prev['csat']), 'deltaUnit' => ' pts', 'spark' => $trend['rating'], 'hint' => 'Share of rated responses scoring 4 or 5 out of 5.']) ?>
  <?= partial('kpi', ['label' => 'Net Promoter Score', 'value' => $summary['nps'] ?? '—', 'delta' => $d($summary['nps'], $prev['nps']), 'deltaUnit' => ' pts', 'spark' => $trend['nps'], 'hint' => '% promoters (9–10) minus % detractors (0–6). Ranges from −100 to 100.']) ?>
</section>

<section class="grid g-main">
  <div class="card">
    <div class="card__head">
      <div><h3>Sentiment over time</h3><p class="muted small">Positive vs negative feedback <?= $trend['weekly'] ? 'per week' : 'per day' ?></p></div>
      <div class="legend"><span class="lg lg--pos">Positive</span><span class="lg lg--neg">Negative</span></div>
    </div>
    <div class="chart chart--lg" data-chart="<?= ja(['type' => 'area', 'labels' => $trend['labels'], 'series' => [
        ['name' => 'Positive', 'values' => $trend['positive'], 'color' => 'var(--accent)', 'fill' => true],
        ['name' => 'Negative', 'values' => $trend['negative'], 'color' => 'var(--neg)', 'fill' => true],
    ]]) ?>"></div>
  </div>
  <div class="card">
    <div class="card__head"><div><h3>Feedback by source</h3><p class="muted small">Where responses come from · sentiment score</p></div></div>
    <?= partial('bars', ['items' => $sources, 'empty' => 'Add ?src=… to your links to compare sources.']) ?>
    <div class="donut-row">
      <div class="donut" data-chart="<?= ja(['type' => 'donut', 'segments' => [
          ['label' => 'Positive', 'value' => $summary['labels']['positive'], 'color' => 'var(--accent)'],
          ['label' => 'Neutral', 'value' => $summary['labels']['neutral'], 'color' => '#c9c9ce'],
          ['label' => 'Negative', 'value' => $summary['labels']['negative'], 'color' => 'var(--neg)'],
      ], 'center' => ($summary['positive_pct'] ?? 0) . '%', 'sub' => 'positive']) ?>"></div>
      <ul class="keylist">
        <li><i style="background:var(--accent)"></i>Positive <strong><?= number($summary['labels']['positive']) ?></strong></li>
        <li><i style="background:#c9c9ce"></i>Neutral <strong><?= number($summary['labels']['neutral']) ?></strong></li>
        <li><i style="background:var(--neg)"></i>Negative <strong><?= number($summary['labels']['negative']) ?></strong></li>
      </ul>
    </div>
  </div>
</section>

<section class="grid g-2">
  <div class="card">
    <div class="card__head">
      <div><h3>Needs a response</h3><p class="muted small">Unhappy customers and follow-up requests. Reply within 24 hours.</p></div>
      <a class="btn btn--ghost btn--sm" href="<?= url('app/inbox', ['sentiment' => 'negative']) ?>">View all</a>
    </div>
    <?php if (!$needs): ?>
      <div class="empty-sm"><?= icon('check') ?> You’re all caught up. Nice work.</div>
    <?php else: ?>
      <ul class="queue">
        <?php foreach ($needs as $r):
          $age = time() - strtotime($r['created_at'] . ' UTC');
          $left = 86400 - $age; ?>
          <li>
            <a href="<?= url('app/inbox/' . $r['id']) ?>">
              <span class="avatar avatar--sm avatar--<?= e($r['sentiment_label'] ?: 'neutral') ?>"><?= e(initials($r['name'] ?: '?')) ?></span>
              <span class="queue__body"><strong><?= e($r['name'] ?: ($r['email'] ?: 'Anonymous')) ?></strong>
                <span class="muted small"><?= e(str_limit($r['quote'] ?: 'Left a low score', 70)) ?></span></span>
              <span class="clock <?= $left < 0 ? 'clock--late' : ($left < 21600 ? 'clock--soon' : '') ?>">
                <?= $left < 0 ? 'Overdue ' . (-$left >= 172800 ? floor(-$left / 86400) . 'd' : floor(-$left / 3600) . 'h') : floor($left / 3600) . 'h left' ?></span>
            </a>
          </li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
  </div>
  <div class="card card--ink">
    <div class="card__head"><div><h3><?= icon('sparkle', 'i i--sm') ?> Smart summary</h3><p class="small">Written from your last <?= e($range === 'all' ? 'year' : $range . ' days') ?> of feedback</p></div></div>
    <ul class="highlights">
      <?php foreach ($highlights as $h): ?><li class="hl hl--<?= e($h['tone']) ?>"><?= e($h['text']) ?></li><?php endforeach; ?>
    </ul>
    <a class="btn btn--light btn--sm" href="<?= url('app/ask') ?>"><?= icon('message') ?> Ask your feedback a question</a>
  </div>
</section>

<section class="grid g-2">
  <div class="card">
    <div class="card__head"><div><h3>Fix first</h3><p class="muted small">Themes ranked by impact (negative mentions × how often they’re negative)</p></div></div>
    <?php if (!$themes['fix']): ?><p class="empty-sm muted">No recurring issues detected. 🎉</p><?php else: ?>
      <ol class="themes">
        <?php foreach ($themes['fix'] as $i => $t): ?>
          <li><span class="themes__n"><?= sprintf('%02d', $i + 1) ?></span>
            <div class="themes__body"><strong><?= e($t['name']) ?></strong>
              <div class="split"><span class="split__neg" style="width:<?= $t['negative_pct'] ?>%"></span><span class="split__pos" style="width:<?= $t['positive_pct'] ?>%"></span></div>
              <?php if ($t['sample_neg']): ?><p class="muted small">“<?= e($t['sample_neg']) ?>”</p><?php endif; ?></div>
            <span class="themes__val"><?= (int)$t['negative'] ?> <small>neg</small></span></li>
        <?php endforeach; ?>
      </ol>
    <?php endif; ?>
  </div>
  <div class="card">
    <div class="card__head"><div><h3>What customers love</h3><p class="muted small">Your strengths — keep doing these</p></div></div>
    <?php if (!$themes['love']): ?><p class="empty-sm muted">Praise will show up here as feedback comes in.</p><?php else: ?>
      <ol class="themes themes--love">
        <?php foreach ($themes['love'] as $i => $t): ?>
          <li><span class="themes__n"><?= sprintf('%02d', $i + 1) ?></span>
            <div class="themes__body"><strong><?= e($t['name']) ?></strong>
              <?php if ($t['sample']): ?><p class="muted small">“<?= e($t['sample']) ?>”</p><?php endif; ?></div>
            <span class="themes__val"><?= (int)$t['positive'] ?> <small>pos</small></span></li>
        <?php endforeach; ?>
      </ol>
    <?php endif; ?>
  </div>
</section>

<section class="grid g-main">
  <div class="card">
    <div class="card__head"><div><h3>Latest feedback</h3></div><a class="btn btn--ghost btn--sm" href="<?= url('app/inbox') ?>">Open inbox</a></div>
    <?php if (!$latest): ?><p class="empty-sm muted">Nothing yet. Responses appear here the moment they arrive.</p><?php endif; ?>
    <div class="fblist"><?php foreach ($latest as $r) echo partial('feedback_row', ['r' => $r]); ?></div>
  </div>
  <?php if ($shareSurvey): $link = App\SurveyController::publicUrl($shareSurvey); ?>
    <div class="card card--inset share-mini">
      <div class="card__head"><div><h3>Collect more</h3><p class="muted small"><?= e($shareSurvey['title']) ?> · <span class="pill pill--<?= e($shareSurvey['status']) ?>"><?= e(ucfirst($shareSurvey['status'])) ?></span></p></div></div>
      <div class="qrbox"><img src="<?= url('app/surveys/' . $shareSurvey['id'] . '/qr.svg') ?>" alt="QR code for <?= e($shareSurvey['title']) ?>"></div>
      <div class="copy"><input class="input" value="<?= e($link) ?>" readonly><button class="btn btn--icon" data-copy="<?= e($link) ?>" aria-label="Copy link"><?= icon('copy') ?></button></div>
      <div class="row">
        <a class="btn btn--primary btn--sm" href="<?= url('app/surveys/' . $shareSurvey['id'] . '/share') ?>"><?= icon('link') ?> Sharing kit</a>
        <a class="btn btn--ghost btn--sm" href="<?= url('app/surveys/' . $shareSurvey['id'] . '/sign') ?>" target="_blank"><?= icon('printer') ?> Print sign</a>
      </div>
    </div>
  <?php endif; ?>
</section>
