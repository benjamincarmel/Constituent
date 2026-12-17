<?php
/**
 * Signed-in shell: sidebar navigation + top bar + page content.
 * Nav items are defined here; add a page by adding an entry to $nav.
 * Each item: [route, label, icon, badgeCount|null, ownerOnly]
 */
use App\Auth;
use App\DB;

$user = Auth::user();
$biz = Auth::business();
if (Auth::isAdmin()) {
    $pending = (int)DB::value("SELECT COUNT(*) FROM {businesses} WHERE status = 'pending'");
    $nav = [
        'Platform' => [
            ['admin', 'Overview', 'grid', null],
            ['admin/businesses', 'Businesses', 'building', $pending ?: null],
            ['admin/users', 'Users', 'users', null],
        ],
        'System' => [
            ['admin/settings', 'Settings', 'settings', null],
            ['admin/audit', 'Audit log', 'clock', null],
        ],
    ];
} else {
    $newCount = (int)DB::value("SELECT COUNT(*) FROM {responses} WHERE business_id = ? AND status = 'new'", [$biz['id']]);
    $nav = [
        'Listen' => [
            ['app', 'Overview', 'grid', null],
            ['app/inbox', 'Inbox', 'inbox', $newCount ?: null],
            ['app/insights', 'Insights', 'chart', null],
            ['app/ask', 'Ask your feedback', 'sparkle', null],
            ['app/customers', 'Customers', 'users', null],
        ],
        'Collect' => [
            ['app/surveys', 'Surveys', 'survey', null],
            ['app/testimonials', 'Testimonials', 'quote', null],
            ['app/export', 'Export', 'download', null],
        ],
    ];
    if (Auth::isOwner()) {
        $nav['Workspace'] = [['app/settings', 'Settings', 'settings', null], ['app/team', 'Team', 'user', null]];
    }
}
// Exact match for the two "home" routes, prefix match for the rest.
$isActive = fn(string $r) => in_array($r, ['app', 'admin'], true) ? current_route() === $r : route_is($r);
?>
<!doctype html>
<html lang="en">
<head><?php include __DIR__ . '/../partials/head.php'; ?></head>
<body class="app">
<?php if (Auth::impersonating()): ?>
  <form method="post" action="<?= url('account/return') ?>" class="impersonate">
    <?= csrf_field() ?>
    <?= icon('eye') ?> Viewing <strong><?= e($biz['name'] ?? '') ?></strong> as its owner.
    <button class="btn btn--sm btn--light">Return to admin</button>
  </form>
<?php endif; ?>
<div class="shell">
  <aside class="side" id="side">
    <div class="side__top">
      <?php include __DIR__ . '/../partials/brand.php'; ?>
    </div>
    <?php if ($biz): ?>
      <div class="workspace">
        <?php if ($biz['logo_path']): ?>
          <img src="<?= e(upload_url($biz['logo_path'])) ?>" alt="" class="workspace__logo">
        <?php else: ?>
          <span class="workspace__logo workspace__logo--initials" style="--c:<?= e(safe_color($biz['brand_color'])) ?>"><?= e(initials($biz['name'])) ?></span>
        <?php endif; ?>
        <div class="workspace__meta">
          <strong><?= e($biz['name']) ?></strong>
          <span><?= e($biz['industry'] ?: 'Workspace') ?></span>
        </div>
      </div>
    <?php else: ?>
      <div class="workspace">
        <span class="workspace__logo workspace__logo--initials" style="--c:#111"><?= icon('shield', 'i i--sm') ?></span>
        <div class="workspace__meta"><strong>Admin console</strong><span>Instance owner</span></div>
      </div>
    <?php endif; ?>
    <nav class="nav" aria-label="Main">
      <?php foreach ($nav as $group => $items): ?>
        <div class="nav__label"><?= e($group) ?></div>
        <?php foreach ($items as [$route, $label, $ic, $badge]): ?>
          <a href="<?= url($route) ?>" class="<?= $isActive($route) ? 'is-active' : '' ?>">
            <?= icon($ic) ?><span><?= e($label) ?></span>
            <?php if ($badge): ?><em class="nav__badge"><?= (int)$badge ?></em><?php endif; ?>
          </a>
        <?php endforeach; ?>
      <?php endforeach; ?>
    </nav>
    <div class="side__foot">
      <details class="usermenu">
        <summary>
          <span class="avatar"><?= e(initials($user['name'])) ?></span>
          <span class="usermenu__name"><strong><?= e($user['name']) ?></strong><small><?= e(ucfirst($user['role'])) ?></small></span>
          <?= icon('more') ?>
        </summary>
        <div class="usermenu__pop">
          <a href="<?= url('account') ?>"><?= icon('user') ?> Account</a>
          <form method="post" action="<?= url('logout') ?>"><?= csrf_field() ?><button><?= icon('logout') ?> Sign out</button></form>
        </div>
      </details>
    </div>
  </aside>
  <div class="scrim" data-close-nav></div>
  <main class="main">
    <header class="topbar">
      <button class="btn btn--icon topbar__menu" data-open-nav aria-label="Open menu"><?= icon('menu') ?></button>
      <?php if ($biz): ?>
        <form class="search" action="<?= url('app/inbox') ?>" method="get" role="search">
          <?php if (!config('app.pretty_urls', true)): ?><input type="hidden" name="r" value="app/inbox"><?php endif; ?>
          <?= icon('search') ?>
          <input type="search" name="q" placeholder="Search feedback, customers, order refs…" value="<?= e(route_is('app/inbox') ? input('q', '') : '') ?>">
        </form>
        <a class="btn btn--primary btn--sm topbar__cta" href="<?= url('app/surveys/new') ?>"><?= icon('plus') ?> New survey</a>
      <?php else: ?>
        <form class="search" action="<?= url('admin/businesses') ?>" method="get" role="search">
          <?php if (!config('app.pretty_urls', true)): ?><input type="hidden" name="r" value="admin/businesses"><?php endif; ?>
          <?= icon('search') ?>
          <input type="search" name="q" placeholder="Search businesses or owners…">
        </form>
        <a class="btn btn--primary btn--sm topbar__cta" href="<?= url('admin/businesses/new') ?>"><?= icon('plus') ?> Add business</a>
      <?php endif; ?>
    </header>
    <div class="page">
      <?php include __DIR__ . '/../partials/flash.php'; ?>
      <?= $content ?>
    </div>
    <?php if ($ft = setting('footer_text')): ?><footer class="foot muted small"><?= e($ft) ?></footer><?php endif; ?>
  </main>
</div>
<script src="<?= asset('js/charts.js') ?>"></script>
<script src="<?= asset('js/app.js') ?>"></script>
</body>
</html>
