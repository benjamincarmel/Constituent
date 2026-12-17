<div class="page-head">
  <div><h1>Businesses</h1><p class="muted">Every small-business customer on this instance. Add, approve, suspend or remove access.</p></div>
  <a class="btn btn--primary" href="<?= url('admin/businesses/new') ?>"><?= icon('plus') ?> Add business</a>
</div>
<nav class="tabs">
  <?php foreach (['' => 'All', 'active' => 'Active', 'pending' => 'Pending', 'suspended' => 'Suspended'] as $k => $l): ?>
    <a class="<?= $status === $k ? 'is-active' : '' ?>" href="<?= url('admin/businesses', array_filter(['status' => $k, 'q' => $q])) ?>"><?= $l ?> <em><?= $k === '' ? array_sum($counts) : ($counts[$k] ?? 0) ?></em></a>
  <?php endforeach; ?>
</nav>
<form class="filterbar" method="get" action="<?= url('admin/businesses') ?>">
  <?php if (!config('app.pretty_urls', true)): ?><input type="hidden" name="r" value="admin/businesses"><?php endif; ?>
  <input type="hidden" name="status" value="<?= e($status) ?>">
  <div class="search search--inline"><?= icon('search') ?><input type="search" name="q" value="<?= e($q) ?>" placeholder="Search business, owner or email"></div>
</form>
<div class="card card--flush">
  <?php if (!$rows): ?>
    <div class="empty"><?= icon('building', 'i i--xl') ?><h3>No businesses</h3><p class="muted">Add your first small-business customer to get started.</p></div>
  <?php else: ?>
    <table class="table table--rows">
      <thead><tr><th>Business</th><th>Status</th><th>Surveys</th><th>Responses</th><th>30 days</th><th>Owner last seen</th><th></th></tr></thead>
      <tbody>
        <?php foreach ($rows as $r): ?>
          <tr data-href="<?= url('admin/businesses/' . $r['id']) ?>">
            <td><div class="person"><?php if ($r['logo_path']): ?><img class="workspace__logo" src="<?= e(upload_url($r['logo_path'])) ?>" alt=""><?php else: ?><span class="workspace__logo workspace__logo--initials" style="--c:<?= e(safe_color($r['brand_color'])) ?>"><?= e(initials($r['name'])) ?></span><?php endif; ?>
              <div><strong><?= e($r['name']) ?></strong><span class="muted small"><?= e($r['owner_name']) ?> · <?= e($r['owner_email']) ?></span></div></div></td>
            <td><span class="pill pill--<?= e($r['status']) ?>"><?= e(ucfirst($r['status'])) ?></span></td>
            <td><?= (int)$r['surveys'] ?><?= (int)$r['max_surveys'] ? '<span class="muted small"> / ' . (int)$r['max_surveys'] . '</span>' : '' ?></td>
            <td><?= number($r['responses']) ?></td>
            <td><?= number($r['responses30']) ?></td>
            <td class="muted small"><?= e(time_ago($r['last_login_at'])) ?></td>
            <td class="right" data-nohref>
              <form method="post" action="<?= url('admin/businesses/' . $r['id'] . '/status') ?>" class="row row--end"><?= csrf_field() ?>
                <?php if ($r['status'] === 'pending'): ?><button name="status" value="active" class="btn btn--primary btn--sm">Approve</button>
                <?php elseif ($r['status'] === 'active'): ?><button name="status" value="suspended" class="btn btn--ghost btn--sm" data-confirm-click="Suspend <?= e($r['name']) ?>? Their forms will stop accepting feedback.">Suspend</button>
                <?php else: ?><button name="status" value="active" class="btn btn--ghost btn--sm">Reactivate</button><?php endif; ?>
              </form>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  <?php endif; ?>
</div>
