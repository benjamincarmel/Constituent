<?php
/** Unified feedback inbox with status tabs, filters and bulk actions. */
$tabUrl = fn(string $st) => url('app/inbox', array_merge(array_diff_key($f, ['status' => 1, 'page' => 1]), ['status' => $st]));
$pageUrl = fn(int $p) => url('app/inbox', array_merge($f, ['page' => $p]));
?>
<div class="page-head">
  <div><h1>Inbox</h1><p class="muted"><?= number($total) ?> <?= $total === 1 ? 'response' : 'responses' ?> · every piece of feedback, scored for sentiment automatically.</p></div>
  <a class="btn btn--ghost" href="<?= url('app/export') ?>"><?= icon('download') ?> Export</a>
</div>

<nav class="tabs">
  <?php foreach (['inbox' => 'All open', 'new' => 'New', 'progress' => 'In progress', 'resolved' => 'Resolved', 'archived' => 'Archived'] as $k => $l): ?>
    <a href="<?= $tabUrl($k) ?>" class="<?= ($f['status'] ?? 'inbox') === $k ? 'is-active' : '' ?>"><?= $l ?> <em><?= number($counts[$k] ?? 0) ?></em></a>
  <?php endforeach; ?>
</nav>

<form class="filterbar" method="get" action="<?= url('app/inbox') ?>" data-autosubmit>
  <?php if (!config('app.pretty_urls', true)): ?><input type="hidden" name="r" value="app/inbox"><?php endif; ?>
  <input type="hidden" name="status" value="<?= e($f['status'] ?? 'inbox') ?>">
  <div class="search search--inline"><?= icon('search') ?><input type="search" name="q" value="<?= e($f['q'] ?? '') ?>" placeholder="Search words, names, refs…" data-noauto></div>
  <select name="sentiment" aria-label="Sentiment"><option value="">Any sentiment</option>
    <?php foreach (['positive' => 'Positive', 'neutral' => 'Neutral', 'negative' => 'Negative'] as $k => $l): ?><option value="<?= $k ?>" <?= ($f['sentiment'] ?? '') === $k ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select>
  <select name="score" aria-label="Score"><option value="">Any score</option>
    <?php foreach (['high' => 'Rating 4–5', 'low' => 'Rating 1–2', 'promoter' => 'NPS promoters', 'passive' => 'NPS passives', 'detractor' => 'NPS detractors'] as $k => $l): ?><option value="<?= $k ?>" <?= ($f['score'] ?? '') === $k ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select>
  <?php if (count($surveys) > 1): ?>
    <select name="survey" aria-label="Survey"><option value="">All surveys</option>
      <?php foreach ($surveys as $s): ?><option value="<?= (int)$s['id'] ?>" <?= (int)($f['survey'] ?? 0) === (int)$s['id'] ? 'selected' : '' ?>><?= e($s['title']) ?></option><?php endforeach; ?></select>
  <?php endif; ?>
  <?php if ($sources): ?>
    <select name="source" aria-label="Source"><option value="">Any source</option>
      <?php foreach ($sources as $src): ?><option value="<?= e($src) ?>" <?= ($f['source'] ?? '') === $src ? 'selected' : '' ?>><?= e($src) ?></option><?php endforeach; ?></select>
  <?php endif; ?>
  <?php if ($tags): ?>
    <select name="tag" aria-label="Tag"><option value="">Any tag</option>
      <?php foreach ($tags as $t): ?><option value="<?= (int)$t['id'] ?>" <?= (int)($f['tag'] ?? 0) === (int)$t['id'] ? 'selected' : '' ?>><?= e($t['name']) ?></option><?php endforeach; ?></select>
  <?php endif; ?>
  <select name="range" aria-label="Date"><option value="">Any time</option>
    <?php foreach (App\DashboardController::RANGES as $k => $l): if ($k === 'all') continue; ?><option value="<?= $k ?>" <?= ($f['range'] ?? '') === (string)$k ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select>
  <label class="chipcheck"><input type="checkbox" name="followup" value="1" <?= !empty($f['followup']) ? 'checked' : '' ?>><span><?= icon('flag', 'i i--xs') ?> Wants follow-up</span></label>
  <label class="chipcheck"><input type="checkbox" name="starred" value="1" <?= !empty($f['starred']) ? 'checked' : '' ?>><span>★ Starred</span></label>
  <?php if (count(array_diff_key($f, ['status' => 1])) > 0): ?><a class="small" href="<?= $tabUrl($f['status'] ?? 'inbox') ?>">Clear filters</a><?php endif; ?>
</form>

<?php if (!empty($f['email'])): ?><div class="flash flash--info"><?= icon('user') ?><span>Showing feedback from <strong><?= e($f['email']) ?></strong></span></div><?php endif; ?>

<div class="card card--flush">
  <form id="bulk" method="post" action="<?= url('app/inbox/bulk') ?>" class="bulkbar" data-bulkbar hidden>
    <?= csrf_field() ?>
    <span><strong data-bulk-count>0</strong> selected</span>
    <button name="action" value="progress" class="btn btn--ghost btn--sm">In progress</button>
    <button name="action" value="resolved" class="btn btn--ghost btn--sm"><?= icon('check') ?> Resolve</button>
    <button name="action" value="archived" class="btn btn--ghost btn--sm">Archive</button>
    <?php if ($tags): ?>
      <select name="action" class="input input--sm" onchange="this.form.submit()"><option value="">Add tag…</option>
        <?php foreach ($tags as $t): ?><option value="tag:<?= (int)$t['id'] ?>"><?= e($t['name']) ?></option><?php endforeach; ?></select>
    <?php endif; ?>
    <?php if (App\Auth::isOwner()): ?><button name="action" value="delete" class="btn btn--danger btn--sm" data-confirm-click="Delete the selected feedback permanently?"><?= icon('trash') ?></button><?php endif; ?>
  </form>
  <?php if (!$rows): ?>
    <div class="empty"><?= icon('inbox', 'i i--xl') ?><h3>Nothing here</h3><p class="muted">No feedback matches these filters.</p></div>
  <?php else: ?>
    <div class="fblist fblist--inbox">
      <label class="fb-all"><input type="checkbox" data-bulk-all> Select all on this page</label>
      <?php foreach ($rows as $r) echo partial('feedback_row', ['r' => $r, 'tags' => $tagMap[(int)$r['id']] ?? [], 'selectable' => true]); ?>
    </div>
  <?php endif; ?>
</div>

<?php if ($pages > 1): ?>
  <nav class="pager">
    <?php if ($page > 1): ?><a class="btn btn--ghost btn--sm" href="<?= $pageUrl($page - 1) ?>"><?= icon('back') ?> Newer</a><?php endif; ?>
    <span class="muted small">Page <?= $page ?> of <?= $pages ?></span>
    <?php if ($page < $pages): ?><a class="btn btn--ghost btn--sm" href="<?= $pageUrl($page + 1) ?>">Older <?= icon('chevron') ?></a><?php endif; ?>
  </nav>
<?php endif; ?>
