<?php
/** Add a business (when $b is null) or manage an existing one. */
$tzs = DateTimeZone::listIdentifiers();
$defTz = $b['timezone'] ?? (string)config('app.timezone', 'UTC');
?>
<div class="page-head">
  <div><a class="back" href="<?= url('admin/businesses') ?>"><?= icon('back', 'i i--sm') ?> Businesses</a>
    <h1 class="row"><?= $b ? e($b['name']) . ' <span class="pill pill--' . e($b['status']) . '">' . e(ucfirst($b['status'])) . '</span>' : 'Add a business' ?></h1>
    <?php if ($b): ?><p class="muted">Created <?= e(fmt_date($b['created_at'], 'M j, Y')) ?> · <?= number($usage) ?> responses this month<?= (int)$b['max_responses_month'] ? ' of ' . number($b['max_responses_month']) : '' ?></p><?php endif; ?>
  </div>
  <?php if ($b): ?>
    <div class="row">
      <?php if ($b['status'] === 'active'): ?>
        <form method="post" action="<?= url('admin/businesses/' . $b['id'] . '/impersonate') ?>"><?= csrf_field() ?><button class="btn btn--ghost"><?= icon('eye') ?> Sign in as owner</button></form>
      <?php endif; ?>
      <form method="post" action="<?= url('admin/businesses/' . $b['id'] . '/status') ?>"><?= csrf_field() ?>
        <?php if ($b['status'] === 'active'): ?><button name="status" value="suspended" class="btn btn--ghost" data-confirm-click="Suspend access for <?= e($b['name']) ?>?">Suspend access</button>
        <?php else: ?><button name="status" value="active" class="btn btn--primary"><?= $b['status'] === 'pending' ? 'Approve' : 'Restore access' ?></button><?php endif; ?>
      </form>
    </div>
  <?php endif; ?>
</div>

<?php if ($b): ?>
  <section class="grid g-4">
    <?= partial('kpi', ['label' => 'Responses · 30 days', 'value' => number($summary['responses'])]) ?>
    <?= partial('kpi', ['label' => 'Sentiment', 'value' => $summary['sentiment_index'] ?? '—', 'unit' => '/100']) ?>
    <?= partial('kpi', ['label' => 'CSAT', 'value' => $summary['csat'] !== null ? $summary['csat'] . '%' : '—']) ?>
    <?= partial('kpi', ['label' => 'Surveys', 'value' => count($surveys)]) ?>
  </section>
<?php endif; ?>

<section class="grid g-main">
  <form class="card stack" method="post" action="<?= url($b ? 'admin/businesses/' . $b['id'] : 'admin/businesses/new') ?>">
    <?= csrf_field() ?>
    <h3>Business</h3>
    <div class="grid g-2 g-tight">
      <label class="field"><span>Business name</span><input class="input" name="name" value="<?= e($b['name'] ?? old('name')) ?>" required></label>
      <label class="field"><span>Industry</span><input class="input" name="industry" value="<?= e($b['industry'] ?? old('industry')) ?>" placeholder="Café, salon, dental…"></label>
      <label class="field"><span>Timezone</span><select class="input" name="timezone"><?php foreach ($tzs as $tz): ?><option <?= $defTz === $tz ? 'selected' : '' ?>><?= e($tz) ?></option><?php endforeach; ?></select></label>
    </div>
    <?php if (!$b): ?>
      <h3>Owner login</h3>
      <div class="grid g-2 g-tight">
        <label class="field"><span>Owner name</span><input class="input" name="owner_name" value="<?= e(old('owner_name')) ?>" required></label>
        <label class="field"><span>Owner email</span><input class="input" type="email" name="email" value="<?= e(old('email')) ?>" required></label>
        <label class="field"><span>Password</span><input class="input" type="text" name="password" minlength="8" placeholder="Leave blank to generate"></label>
      </div>
      <label class="check"><input type="checkbox" name="send_welcome" value="1" checked><span>Email the owner their login details</span></label>
    <?php endif; ?>
    <h3>Limits <small class="muted">(0 = unlimited)</small></h3>
    <div class="grid g-3 g-tight">
      <label class="field"><span>Surveys</span><input class="input" type="number" min="0" name="max_surveys" value="<?= (int)($b['max_surveys'] ?? setting('default_max_surveys', 0)) ?>"></label>
      <label class="field"><span>Responses / month</span><input class="input" type="number" min="0" name="max_responses_month" value="<?= (int)($b['max_responses_month'] ?? setting('default_max_responses', 0)) ?>"></label>
      <label class="field"><span>Team logins</span><input class="input" type="number" min="0" name="max_members" value="<?= (int)($b['max_members'] ?? setting('default_max_members', 3)) ?>"></label>
    </div>
    <?php if ($b): ?>
      <label class="field"><span>Private admin notes</span><textarea class="input" name="admin_notes" rows="3" placeholder="Only admins see this."><?= e($b['admin_notes']) ?></textarea></label>
    <?php endif; ?>
    <div class="row row--end"><button class="btn btn--primary"><?= $b ? 'Save changes' : 'Create business' ?></button></div>
  </form>

  <?php if ($b): ?>
    <div class="stack">
      <div class="card stack">
        <h3>Logins</h3>
        <ul class="mini-list">
          <?php foreach ($users as $u): ?>
            <li class="person"><span class="avatar avatar--sm"><?= e(initials($u['name'])) ?></span><div><strong><?= e($u['name']) ?></strong> <span class="pill pill--<?= $u['status'] === 'active' ? 'live' : 'suspended' ?>"><?= e($u['role']) ?></span><span class="muted small"><?= e($u['email']) ?> · <?= e(time_ago($u['last_login_at'])) ?></span></div></li>
          <?php endforeach; ?>
        </ul>
        <a class="small" href="<?= url('admin/users', ['q' => $b['name']]) ?>">Manage logins</a>
      </div>
      <div class="card stack">
        <h3>Surveys</h3>
        <?php if (!$surveys): ?><p class="muted small">None yet.</p><?php endif; ?>
        <ul class="mini-list"><?php foreach ($surveys as $s): ?><li><span class="pill pill--<?= e($s['status']) ?>"><?= e($s['status']) ?></span> <?= e($s['title']) ?> <span class="muted small">· <?= number($s['response_count']) ?></span></li><?php endforeach; ?></ul>
      </div>
      <form class="card card--danger stack" method="post" action="<?= url('admin/businesses/' . $b['id'] . '/delete') ?>">
        <?= csrf_field() ?>
        <h3>Delete business</h3>
        <p class="muted small">Permanently removes the business, its logins, surveys and every response. Type <strong><?= e($b['name']) ?></strong> to confirm.</p>
        <input class="input" name="confirm" autocomplete="off">
        <button class="btn btn--danger"><?= icon('trash') ?> Delete forever</button>
      </form>
    </div>
  <?php endif; ?>
</section>
