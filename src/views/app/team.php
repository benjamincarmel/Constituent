<?php $members_count = count(array_filter($members, fn($m) => $m['role'] === 'member')); ?>
<div class="page-head"><div><h1>Team</h1><p class="muted">Give staff their own login to triage and reply to feedback.<?= (int)$b['max_members'] > 0 ? ' ' . $members_count . ' of ' . (int)$b['max_members'] . ' seats used.' : '' ?></p></div></div>
<section class="grid g-main">
  <div class="card card--flush">
    <table class="table table--rows">
      <thead><tr><th>Person</th><th>Role</th><th>Last sign-in</th><th></th></tr></thead>
      <tbody>
        <?php foreach ($members as $m): ?>
          <tr>
            <td><div class="person"><span class="avatar avatar--sm"><?= e(initials($m['name'])) ?></span><div><strong><?= e($m['name']) ?></strong><span class="muted small"><?= e($m['email']) ?></span></div></div></td>
            <td><span class="pill pill--<?= $m['role'] === 'owner' ? 'live' : 'draft' ?>"><?= e(ucfirst($m['role'])) ?></span></td>
            <td class="muted small"><?= e(time_ago($m['last_login_at'])) ?></td>
            <td class="right"><?php if ($m['role'] === 'member'): ?>
              <form method="post" action="<?= url('app/team/' . $m['id'] . '/delete') ?>" data-confirm="Remove <?= e($m['name']) ?>?"><?= csrf_field() ?><button class="btn btn--ghost btn--sm">Remove</button></form>
            <?php endif; ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <form class="card stack" method="post" action="<?= url('app/team') ?>">
    <?= csrf_field() ?>
    <h3>Add a team member</h3>
    <label class="field"><span>Name</span><input class="input" name="name" required></label>
    <label class="field"><span>Email</span><input class="input" type="email" name="email" required></label>
    <label class="field"><span>Temporary password</span><input class="input" name="password" minlength="8" required value="<?= e(substr(str_replace(['+', '/', '='], '', base64_encode(random_bytes(9))), 0, 12)) ?>"></label>
    <label class="check"><input type="checkbox" name="send_welcome" value="1" checked><span>Email them their login</span></label>
    <button class="btn btn--primary"><?= icon('plus') ?> Add member</button>
    <p class="help">Members can use the inbox, insights, surveys and exports. Only owners can change settings or the team.</p>
  </form>
</section>
