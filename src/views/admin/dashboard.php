<div class="page-head">
  <div><p class="eyebrow">Admin console</p><h1>Platform overview</h1></div>
  <a class="btn btn--primary" href="<?= url('admin/businesses/new') ?>"><?= icon('plus') ?> Add business</a>
</div>

<section class="grid g-4">
  <?= partial('kpi', ['label' => 'Active businesses', 'value' => number($stats['active']), 'hint' => $stats['suspended'] . ' suspended']) ?>
  <?= partial('kpi', ['label' => 'Responses · 30 days', 'value' => number($stats['responses30']), 'spark' => $trend['count']]) ?>
  <?= partial('kpi', ['label' => 'Live surveys', 'value' => number($stats['live']), 'hint' => $stats['surveys'] . ' surveys in total']) ?>
  <?= partial('kpi', ['label' => 'Logins', 'value' => number($stats['users'])]) ?>
</section>

<?php if ($pending): ?>
  <section class="card">
    <div class="card__head"><div><h3>Awaiting approval <span class="nav__badge"><?= count($pending) ?></span></h3><p class="muted small">Self-signups wait here until you approve them.</p></div></div>
    <table class="table table--rows">
      <?php foreach ($pending as $p): ?>
        <tr><td><strong><?= e($p['name']) ?></strong><div class="muted small"><?= e($p['owner_name']) ?> · <?= e($p['owner_email']) ?></div></td>
          <td class="muted small"><?= e(time_ago($p['created_at'])) ?></td>
          <td class="right"><form method="post" action="<?= url('admin/businesses/' . $p['id'] . '/status') ?>" class="row row--end"><?= csrf_field() ?>
            <button name="status" value="active" class="btn btn--primary btn--sm"><?= icon('check') ?> Approve</button>
            <button name="status" value="suspended" class="btn btn--ghost btn--sm">Decline</button></form></td></tr>
      <?php endforeach; ?>
    </table>
  </section>
<?php endif; ?>

<section class="grid g-main">
  <div class="card">
    <div class="card__head"><div><h3>Platform feedback volume</h3><p class="muted small">Responses per day across every business</p></div></div>
    <div class="chart chart--lg" data-chart="<?= ja(['type' => 'area', 'labels' => $trend['labels'], 'series' => [['name' => 'Responses', 'values' => $trend['count'], 'color' => 'var(--accent)', 'fill' => true]]]) ?>"></div>
  </div>
  <div class="card">
    <div class="card__head"><div><h3>Most active · 30 days</h3></div><a class="btn btn--ghost btn--sm" href="<?= url('admin/businesses') ?>">All</a></div>
    <?= partial('bars', ['items' => array_map(fn($t) => ['name' => $t['name'], 'count' => (int)$t['responses'], 'sentiment' => $t['sentiment'] !== null ? (int)round(((float)$t['sentiment'] + 1) * 50) : null], $top), 'empty' => 'No businesses yet.']) ?>
    <p class="muted small" style="margin-top:12px"><?= number($stats['negative30']) ?> negative responses platform-wide in the last 30 days.</p>
  </div>
</section>

<section class="card">
  <div class="card__head"><div><h3>Recent activity</h3></div><a class="btn btn--ghost btn--sm" href="<?= url('admin/audit') ?>">Audit log</a></div>
  <ul class="timeline timeline--compact">
    <?php foreach ($audit as $a): ?>
      <li><span class="dot"></span><div><strong><?= e($a['user_name'] ?: 'System') ?></strong> <span class="mono small"><?= e($a['action']) ?></span> <span class="muted small"><?= e($a['detail']) ?> · <?= e(time_ago($a['created_at'])) ?></span></div></li>
    <?php endforeach; ?>
    <?php if (!$audit): ?><li class="muted">No activity yet.</li><?php endif; ?>
  </ul>
</section>
