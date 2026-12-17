<?php
/** Insights deep-dive. All series come from App\Insights; charts render via assets/js/charts.js. */
$d = fn($a, $b) => ($a === null || $b === null) ? null : $a - $b;
$pct = fn($a, $b) => !$b ? null : (int)round(($a - $b) / $b * 100);
$npsTotal = max(1, $summary['nps_n']);
?>
<div class="page-head">
  <div><h1>Insights</h1><p class="muted">What customers feel, why, and where to act.</p></div>
  <div class="row">
    <?= partial('filters', ['range' => $range, 'sid' => $sid, 'surveys' => $surveys, 'route' => 'app/insights']) ?>
    <a class="btn btn--ghost" href="<?= url('app/report', array_filter(['range' => $range, 'survey' => $sid])) ?>" target="_blank"><?= icon('printer') ?> Report</a>
  </div>
</div>

<section class="grid g-4">
  <?= partial('kpi', ['label' => 'Responses', 'value' => number($summary['responses']), 'delta' => $pct($summary['responses'], $prev['responses']), 'deltaUnit' => '%', 'spark' => $trend['count']]) ?>
  <?= partial('kpi', ['label' => 'Sentiment index', 'value' => $summary['sentiment_index'] ?? '—', 'unit' => '/100', 'delta' => $d($summary['sentiment_index'], $prev['sentiment_index']), 'deltaUnit' => ' pts', 'spark' => $trend['sentiment']]) ?>
  <?= partial('kpi', ['label' => 'Average rating', 'value' => $summary['rating'] !== null ? number_format($summary['rating'], 2) : '—', 'unit' => '/5', 'delta' => $summary['rating'] !== null && $prev['rating'] !== null ? round($summary['rating'] - $prev['rating'], 2) : null, 'spark' => $trend['rating']]) ?>
  <?= partial('kpi', ['label' => 'NPS', 'value' => $summary['nps'] ?? '—', 'delta' => $d($summary['nps'], $prev['nps']), 'deltaUnit' => ' pts', 'spark' => $trend['nps']]) ?>
</section>

<section class="grid g-main">
  <div class="card">
    <div class="card__head"><div><h3>Volume & sentiment</h3><p class="muted small">Responses <?= $trend['weekly'] ? 'per week' : 'per day' ?> with sentiment index (0–100)</p></div>
      <div class="legend"><span class="lg lg--ink">Responses</span><span class="lg lg--pos">Sentiment</span></div></div>
    <div class="chart chart--lg" data-chart="<?= ja(['type' => 'combo', 'labels' => $trend['labels'],
        'bars' => ['name' => 'Responses', 'values' => $trend['count']],
        'line' => ['name' => 'Sentiment', 'values' => $trend['sentiment'], 'min' => 0, 'max' => 100]]) ?>"></div>
  </div>
  <div class="card card--ink">
    <div class="card__head"><div><h3><?= icon('sparkle', 'i i--sm') ?> Smart summary</h3></div></div>
    <ul class="highlights"><?php foreach ($highlights as $h): ?><li class="hl hl--<?= e($h['tone']) ?>"><?= e($h['text']) ?></li><?php endforeach; ?></ul>
    <a class="btn btn--light btn--sm" href="<?= url('app/ask') ?>"><?= icon('message') ?> Ask a question</a>
  </div>
</section>

<section class="grid g-3">
  <div class="card">
    <div class="card__head"><div><h3>Sentiment mix</h3></div></div>
    <div class="donut-row">
      <div class="donut" data-chart="<?= ja(['type' => 'donut', 'segments' => [
          ['label' => 'Positive', 'value' => $summary['labels']['positive'], 'color' => 'var(--accent)'],
          ['label' => 'Neutral', 'value' => $summary['labels']['neutral'], 'color' => '#c9c9ce'],
          ['label' => 'Negative', 'value' => $summary['labels']['negative'], 'color' => 'var(--neg)'],
      ], 'center' => ($summary['positive_pct'] ?? 0) . '%', 'sub' => 'positive']) ?>"></div>
      <ul class="keylist">
        <li><i style="background:var(--accent)"></i>Positive <strong><?= $summary['positive_pct'] ?? 0 ?>%</strong></li>
        <li><i style="background:#c9c9ce"></i>Neutral <strong><?= $summary['positive_pct'] !== null ? 100 - $summary['positive_pct'] - $summary['negative_pct'] : 0 ?>%</strong></li>
        <li><i style="background:var(--neg)"></i>Negative <strong><?= $summary['negative_pct'] ?? 0 ?>%</strong></li>
      </ul>
    </div>
  </div>
  <div class="card">
    <div class="card__head"><div><h3>NPS breakdown</h3><p class="muted small"><?= number($summary['nps_n']) ?> scored</p></div></div>
    <div class="stackbar">
      <span class="stackbar__det" style="width:<?= round($summary['detractors'] / $npsTotal * 100) ?>%"></span>
      <span class="stackbar__pas" style="width:<?= round($summary['passives'] / $npsTotal * 100) ?>%"></span>
      <span class="stackbar__pro" style="width:<?= round($summary['promoters'] / $npsTotal * 100) ?>%"></span>
    </div>
    <ul class="keylist keylist--row">
      <li><i style="background:var(--neg)"></i>Detractors <strong><?= $summary['detractors'] ?></strong></li>
      <li><i style="background:#c9c9ce"></i>Passives <strong><?= $summary['passives'] ?></strong></li>
      <li><i style="background:var(--accent)"></i>Promoters <strong><?= $summary['promoters'] ?></strong></li>
    </ul>
  </div>
  <div class="card">
    <div class="card__head"><div><h3>Engagement</h3></div></div>
    <dl class="kv kv--big">
      <div><dt>CSAT</dt><dd><?= $summary['csat'] !== null ? $summary['csat'] . '%' : '—' ?></dd></div>
      <div><dt>Left contact details</dt><dd><?= $summary['contact_pct'] !== null ? $summary['contact_pct'] . '%' : '—' ?></dd></div>
      <div><dt>Asked for follow-up</dt><dd><?= number($summary['followups']) ?></dd></div>
      <div><dt>Still new</dt><dd><a href="<?= url('app/inbox', ['status' => 'new']) ?>"><?= number($summary['new']) ?></a></dd></div>
    </dl>
  </div>
</section>

<section class="card">
  <div class="card__head"><div><h3>Themes</h3><p class="muted small">Topics customers mention, with sentiment. Sorted by mentions; “Impact” ranks what to fix first.</p></div></div>
  <?php if (!$themes['all']): ?><p class="empty-sm muted">Themes appear once customers leave written comments.</p><?php else: ?>
    <table class="table">
      <thead><tr><th>Theme</th><th>Mentions</th><th style="width:34%">Sentiment</th><th>Net</th><th>Impact</th><th></th></tr></thead>
      <tbody>
        <?php foreach ($themes['all'] as $t): ?>
          <tr>
            <td><strong><?= e($t['name']) ?></strong></td>
            <td><?= (int)$t['mentions'] ?></td>
            <td><div class="split split--lg"><span class="split__neg" style="width:<?= $t['negative_pct'] ?>%"></span><span class="split__neu" style="width:<?= max(0, 100 - $t['negative_pct'] - $t['positive_pct']) ?>%"></span><span class="split__pos" style="width:<?= $t['positive_pct'] ?>%"></span></div></td>
            <td><span class="net <?= $t['net'] >= 0 ? 'net--pos' : 'net--neg' ?>"><?= $t['net'] > 0 ? '+' : '' ?><?= $t['net'] ?></span></td>
            <td><?= $t['impact'] > 0 ? '<span class="impact" style="--w:' . min(100, $t['impact'] * 10) . '%">' . $t['impact'] . '</span>' : '<span class="muted">—</span>' ?></td>
            <td><a class="small" href="<?= url('app/ask', ['q' => 'What are people saying about ' . strtolower(explode(' ', $t['name'])[0])]) ?>">Explore</a></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  <?php endif; ?>
</section>

<section class="grid g-2">
  <div class="card">
    <div class="card__head"><div><h3>Words in positive feedback</h3></div></div>
    <div class="cloud cloud--pos"><?php $mx = max(1, ...array_values($keywords['positive'] ?: [1])); foreach ($keywords['positive'] as $w => $c): ?><span style="--s:<?= round(0.85 + $c / $mx * 0.9, 2) ?>"><?= e($w) ?> <small><?= $c ?></small></span><?php endforeach; ?>
      <?php if (!$keywords['positive']): ?><p class="muted small">Not enough positive comments yet.</p><?php endif; ?></div>
  </div>
  <div class="card">
    <div class="card__head"><div><h3>Words in negative feedback</h3></div></div>
    <div class="cloud cloud--neg"><?php $mx = max(1, ...array_values($keywords['negative'] ?: [1])); foreach ($keywords['negative'] as $w => $c): ?><span style="--s:<?= round(0.85 + $c / $mx * 0.9, 2) ?>"><?= e($w) ?> <small><?= $c ?></small></span><?php endforeach; ?>
      <?php if (!$keywords['negative']): ?><p class="muted small">No negative comments. 🎉</p><?php endif; ?></div>
  </div>
</section>

<section class="grid g-2">
  <div class="card">
    <div class="card__head"><div><h3>Feedback by source</h3><p class="muted small">From ?src= tags and channels</p></div></div>
    <?= partial('bars', ['items' => $sources, 'empty' => 'No sources yet.']) ?>
  </div>
  <div class="card">
    <div class="card__head"><div><h3>When feedback arrives</h3><p class="muted small">Day × hour, your timezone</p></div></div>
    <div class="heatmap" data-chart="<?= ja(['type' => 'heatmap', 'grid' => $heatmap]) ?>"></div>
  </div>
</section>

<?php foreach ($meta as $key => $items): ?>
  <section class="card">
    <div class="card__head"><div><h3>By <?= e($key) ?></h3><p class="muted small">From the <code><?= e($key) ?>=</code> link parameter</p></div></div>
    <table class="table">
      <thead><tr><th><?= e(ucfirst($key)) ?></th><th>Responses</th><th>Avg rating</th><th>NPS</th><th>Sentiment</th><th>Negative</th></tr></thead>
      <tbody><?php foreach ($items as $i): ?>
        <tr><td><strong><?= e($i['name']) ?></strong></td><td><?= $i['count'] ?></td>
          <td><?= $i['rating'] !== null ? number_format($i['rating'], 2) : '—' ?></td><td><?= $i['nps'] ?? '—' ?></td>
          <td><?= $i['sentiment'] !== null ? '<span class="mini-sent" style="--v:' . (int)$i['sentiment'] . '">' . (int)$i['sentiment'] . '</span>' : '—' ?></td>
          <td><?= $i['negative_pct'] !== null ? $i['negative_pct'] . '%' : '—' ?></td></tr>
      <?php endforeach; ?></tbody>
    </table>
  </section>
<?php endforeach; ?>

<?php if ($sid): ?>
  <h2 class="section-title">Question by question</h2>
  <section class="grid g-2">
    <?php foreach ($questions as $q): ?>
      <div class="card">
        <div class="card__head"><div><h3><?= e($q['label']) ?></h3><p class="muted small"><?= e(App\QuestionTypes::label($q['type'])) ?> · <?= $q['answered'] ?> answers<?= $q['archived'] ? ' · removed' : '' ?><?= isset($q['avg']) && $q['avg'] !== null ? ' · avg ' . $q['avg'] : '' ?></p></div></div>
        <?php if (isset($q['dist'])): ?>
          <div class="chart chart--sm" data-chart="<?= ja(['type' => 'dist', 'labels' => array_map('strval', array_keys($q['dist'])), 'values' => array_values($q['dist']), 'qtype' => $q['type']]) ?>"></div>
        <?php else: ?>
          <?php if (!empty($q['keywords'])): ?><div class="cloud cloud--sm"><?php foreach ($q['keywords'] as $w => $c): ?><span><?= e($w) ?> <small><?= $c ?></small></span><?php endforeach; ?></div><?php endif; ?>
          <ul class="samples"><?php foreach ($q['samples'] ?? [] as $smp): ?><li>“<?= e(str_limit($smp, 180)) ?>”</li><?php endforeach; ?></ul>
          <?php if (empty($q['samples'])): ?><p class="muted small">No answers yet.</p><?php endif; ?>
        <?php endif; ?>
      </div>
    <?php endforeach; ?>
  </section>
<?php elseif ($surveys): ?>
  <p class="muted center small">Pick a survey above to see a question-by-question breakdown.</p>
<?php endif; ?>
