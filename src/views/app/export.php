<div class="page-head">
  <div><h1>Export</h1><p class="muted">Take your data anywhere. <?= number($total) ?> responses on file.</p></div>
</div>
<section class="grid g-main">
  <form class="card stack" method="get" action="<?= url('app/export/download') ?>">
    <?php if (!config('app.pretty_urls', true)): ?><input type="hidden" name="r" value="app/export/download"><?php endif; ?>
    <h3>Download responses</h3>
    <div class="grid g-3 g-tight">
      <label class="field"><span>Survey</span>
        <select class="input" name="survey"><option value="">All surveys</option>
          <?php foreach ($surveys as $s): ?><option value="<?= (int)$s['id'] ?>" <?= $sid === (int)$s['id'] ? 'selected' : '' ?>><?= e($s['title']) ?></option><?php endforeach; ?></select></label>
      <label class="field"><span>Period</span>
        <select class="input" name="range"><?php foreach (App\DashboardController::RANGES as $k => $l): ?><option value="<?= $k ?>" <?= $range === (string)$k ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select></label>
      <label class="field"><span>Sentiment</span>
        <select class="input" name="sentiment"><option value="">All</option><option value="positive">Positive only</option><option value="neutral">Neutral only</option><option value="negative">Negative only</option></select></label>
    </div>
    <div class="field"><span>Format</span>
      <div class="formats">
        <?php $first = true; foreach ($formats as $k => $fm): ?>
          <label class="format"><input type="radio" name="format" value="<?= $k ?>" <?= $first ? 'checked' : '' ?>><span><strong><?= e($fm['label']) ?></strong><small class="muted">.<?= e($fm['ext']) ?> · <?= e($fm['hint']) ?></small></span></label>
        <?php $first = false; endforeach; ?>
      </div>
    </div>
    <div class="row row--end"><button class="btn btn--primary btn--lg"><?= icon('download') ?> Download</button></div>
  </form>
  <div class="stack">
    <div class="card stack">
      <h3><?= icon('printer', 'i i--sm') ?> Insights report</h3>
      <p class="muted small">A one-page summary with KPIs, themes, sentiment and quotes. Print it or save as PDF for your team.</p>
      <a class="btn btn--ghost" href="<?= url('app/report', array_filter(['range' => $range, 'survey' => $sid])) ?>" target="_blank">Open report</a>
    </div>
    <div class="card stack">
      <h3><?= icon('bolt', 'i i--sm') ?> Live sync</h3>
      <p class="muted small">Send every new response to Google Sheets, Zapier, Make or your CRM in real time with a webhook.</p>
      <?php if ($webhook): ?><p class="small"><span class="chip chip--ok">Connected</span> <span class="mono small"><?= e(str_limit($webhook, 40)) ?></span></p><?php endif; ?>
      <?php if (App\Auth::isOwner()): ?><a class="btn btn--ghost" href="<?= url('app/settings') ?>#integrations"><?= $webhook ? 'Manage webhook' : 'Set up webhook' ?></a><?php endif; ?>
    </div>
  </div>
</section>
