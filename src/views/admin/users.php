<div class="page-head"><div><h1>Users</h1><p class="muted">Admins and every business login on this instance.</p></div></div>
<section class="grid g-main">
  <div class="stack">
    <form class="filterbar" method="get" action="<?= url('admin/users') ?>">
      <?php if (!config('app.pretty_urls', true)): ?><input type="hidden" name="r" value="admin/users"><?php endif; ?>
      <div class="search search--inline"><?= icon('search') ?><input type="search" name="q" value="<?= e($q) ?>" placeholder="Search name, email or business"></div>
    </form>
    <div class="card card--flush">
      <table class="table table--rows">
        <thead><tr><th>Person</th><th>Role</th><th>Business</th><th>Last sign-in</th><th></th></tr></thead>
        <tbody>
          <?php foreach ($rows as $u): ?>
            <tr>
              <td><div class="person"><span class="avatar avatar--sm"><?= e(initials($u['name'])) ?></span><div><strong><?= e($u['name']) ?></strong><span class="muted small"><?= e($u['email']) ?></span></div></div></td>
              <td><span class="pill pill--<?= $u['role'] === 'admin' ? 'live' : 'draft' ?>"><?= e(ucfirst($u['role'])) ?></span><?= $u['status'] !== 'active' ? ' <span class="pill pill--suspended">Disabled</span>' : '' ?></td>
              <td><?= $u['business_id'] ? '<a href="' . url('admin/businesses/' . $u['business_id']) . '">' . e($u['business_name']) . '</a>' : '<span class="muted">—</span>' ?></td>
              <td class="muted small"><?= e(time_ago($u['last_login_at'])) ?></td>
              <td class="right">
                <details class="menu">
                  <summary class="btn btn--icon btn--sm" aria-label="Actions"><?= icon('more') ?></summary>
                  <div class="menu__pop menu__pop--wide">
                    <form method="post" action="<?= url('admin/users/' . $u['id'] . '/password') ?>" class="stack"><?= csrf_field() ?>
                      <input class="input input--sm" name="password" minlength="8" placeholder="New password" required><button><?= icon('shield') ?> Reset password</button></form>
                    <form method="post" action="<?= url('admin/users/' . $u['id'] . '/status') ?>"><?= csrf_field() ?><button><?= icon($u['status'] === 'active' ? 'x' : 'check') ?> <?= $u['status'] === 'active' ? 'Disable login' : 'Enable login' ?></button></form>
                    <?php if ($u['role'] !== 'owner'): ?>
                      <form method="post" action="<?= url('admin/users/' . $u['id'] . '/delete') ?>" data-confirm="Delete <?= e($u['email']) ?>?"><?= csrf_field() ?><button class="danger"><?= icon('trash') ?> Delete</button></form>
                    <?php endif; ?>
                  </div>
                </details>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
  <form class="card stack" method="post" action="<?= url('admin/users/new') ?>">
    <?= csrf_field() ?>
    <h3>Add an admin</h3>
    <p class="muted small">Admins can manage every business and platform setting.</p>
    <label class="field"><span>Name</span><input class="input" name="name" required></label>
    <label class="field"><span>Email</span><input class="input" type="email" name="email" required></label>
    <label class="field"><span>Password</span><input class="input" type="password" name="password" minlength="8" required></label>
    <button class="btn btn--primary"><?= icon('plus') ?> Add admin</button>
  </form>
</section>
