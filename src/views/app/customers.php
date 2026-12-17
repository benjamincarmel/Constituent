<?php /** Customers — feedback grouped by email to spot repeat visitors, fans and at-risk customers. */ ?>
<div class="page-head">
  <div><h1>Customers</h1><p class="muted"><?= number($known) ?> known customers · <?= number($repeat) ?> gave feedback more than once</p></div>
</div>
<form class="filterbar" method="get" action="<?= url('app/customers') ?>" data-autosubmit>
  <?php if (!config('app.pretty_urls', true)): ?><input type="hidden" name="r" value="app/customers"><?php endif; ?>
  <div class="search search--inline"><?= icon('search') ?><input type="search" name="q" value="<?= e($q) ?>" placeholder="Search name or email" data-noauto></div>
  <select name="sort" aria-label="Sort">
    <?php foreach (['recent' => 'Most recent', 'responses' => 'Most feedback', 'happiest' => 'Happiest', 'unhappiest' => 'At risk'] as $k => $l): ?>
      <option value="<?= $k ?>" <?= $sort === $k ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?>
  </select>
</form>
<div class="card card--flush">
  <?php if (!$rows): ?>
    <div class="empty"><?= icon('users', 'i i--xl') ?><h3>No known customers yet</h3><p class="muted">Customers appear here when they leave an email, or when you pass <code>?email=</code> in your survey links.</p></div>
  <?php else: ?>
    <table class="table table--rows">
      <thead><tr><th>Customer</th><th>Feedback</th><th>Sentiment</th><th>Avg rating</th><th>NPS</th><th>Open</th><th>Last seen</th></tr></thead>
      <tbody>
        <?php foreach ($rows as $c): $idx = $c['sentiment'] !== null ? (int)round(((float)$c['sentiment'] + 1) * 50) : null; ?>
          <tr data-href="<?= url('app/inbox', ['email' => $c['email'], 'status' => 'all']) ?>">
            <td><div class="person"><span class="avatar avatar--sm"><?= e(initials($c['name'] ?: $c['email'])) ?></span><div><strong><?= e($c['name'] ?: '—') ?></strong><span class="muted small"><?= e($c['email']) ?></span></div></div></td>
            <td><?= (int)$c['responses'] ?></td>
            <td><?= $idx !== null ? '<span class="mini-sent" style="--v:' . $idx . '">' . $idx . '</span>' : '—' ?></td>
            <td><?= $c['rating'] !== null ? stars((float)$c['rating']) : '—' ?></td>
            <td><?= $c['nps_max'] !== null ? ($c['nps_min'] === $c['nps_max'] ? (int)$c['nps_max'] : (int)$c['nps_min'] . '–' . (int)$c['nps_max']) : '—' ?></td>
            <td><?= (int)$c['open_items'] ? '<span class="chip chip--warn">' . (int)$c['open_items'] . '</span>' : '<span class="muted">0</span>' ?></td>
            <td class="muted small"><?= e(time_ago($c['last_seen'])) ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  <?php endif; ?>
</div>
