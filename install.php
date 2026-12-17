<?php
/**
 * Constituent — installation wizard.
 *
 * 1. Requirements  2. Database  3. Your platform & admin  4. Done
 *
 * Refuses to run once config.php exists. To reinstall, delete config.php
 * (and drop the tables). Installation logic lives in src/services/Installer.php.
 */

define('CN_ROOT', __DIR__);
define('CN_VERSION', '1.0.0');
require CN_ROOT . '/src/core/helpers.php';
require CN_ROOT . '/src/core/Database.php';
require CN_ROOT . '/src/core/Core.php';
require CN_ROOT . '/src/core/Auth.php';
require CN_ROOT . '/src/core/Icons.php';
spl_autoload_register(function ($c) {
    foreach (['services', 'controllers'] as $d) {
        $f = CN_ROOT . "/src/$d/" . substr($c, 4) . '.php';
        if (str_starts_with($c, 'App\\') && is_file($f)) { require $f; return; }
    }
});

use App\Installer;

session_name('cn_install');
session_start();
date_default_timezone_set('UTC');
$GLOBALS['CN_CONFIG'] = ['app' => ['url' => Installer::detectUrl(), 'pretty_urls' => false]];

$installed = is_file(CN_ROOT . '/config.php');
$step = $installed ? 'installed' : (string)($_GET['step'] ?? '1');
$error = null;
$token = $_SESSION['install_csrf'] ??= bin2hex(random_bytes(16));
$post = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && hash_equals($token, (string)($_POST['_csrf'] ?? ''));

if (!$installed && $step === '2' && $post) {
    $db = [
        'driver' => 'mysql',
        'host' => trim((string)($_POST['host'] ?? 'localhost')),
        'port' => (int)($_POST['port'] ?? 3306) ?: 3306,
        'name' => trim((string)($_POST['name'] ?? '')),
        'user' => trim((string)($_POST['user'] ?? '')),
        'pass' => (string)($_POST['pass'] ?? ''),
        'prefix' => preg_replace('/[^a-z0-9_]/', '', strtolower((string)($_POST['prefix'] ?? 'cn_'))),
    ];
    try {
        Installer::connect($db);
        $exists = App\DB::value("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = ? AND table_name = ?", [$db['name'], $db['prefix'] . 'users']);
        if ($exists) throw new RuntimeException('Tables with the prefix “' . $db['prefix'] . '” already exist in this database. Choose another prefix or an empty database.');
        $_SESSION['install_db'] = $db;
        header('Location: install.php?step=3');
        exit;
    } catch (Throwable $e) {
        $error = $e instanceof PDOException ? 'Could not connect: ' . $e->getMessage() : $e->getMessage();
    }
}

if (!$installed && $step === '3') {
    if (empty($_SESSION['install_db'])) { header('Location: install.php?step=2'); exit; }
    if ($post) {
        $site = [
            'app_name' => trim((string)($_POST['app_name'] ?? 'Constituent')) ?: 'Constituent',
            'url' => rtrim(trim((string)($_POST['url'] ?? '')), '/'),
            'timezone' => in_array($_POST['timezone'] ?? '', DateTimeZone::listIdentifiers(), true) ? $_POST['timezone'] : 'UTC',
            'pretty_urls' => !empty($_POST['pretty_urls']),
        ];
        $admin = ['name' => trim((string)($_POST['admin_name'] ?? '')), 'email' => strtolower(trim((string)($_POST['admin_email'] ?? ''))), 'password' => (string)($_POST['admin_password'] ?? '')];
        if (!filter_var($site['url'], FILTER_VALIDATE_URL)) $error = 'Enter the full site URL, e.g. https://feedback.example.com';
        elseif ($admin['name'] === '' || !filter_var($admin['email'], FILTER_VALIDATE_EMAIL)) $error = 'Enter your name and a valid email.';
        elseif (strlen($admin['password']) < 8) $error = 'Use at least 8 characters for the admin password.';
        else {
            try {
                Installer::install($_SESSION['install_db'], $site, $admin, !empty($_POST['demo']));
                $_SESSION['install_done'] = ['url' => $site['url'], 'pretty' => $site['pretty_urls'], 'demo' => !empty($_POST['demo']), 'email' => $admin['email']];
                unset($_SESSION['install_db']);
                header('Location: install.php?step=4');
                exit;
            } catch (Throwable $e) {
                $error = $e->getMessage();
            }
        }
    }
}
if ($step === '4' && !empty($_SESSION['install_done'])) {
    $done = $_SESSION['install_done'];
} elseif ($installed) {
    $step = 'installed';
}

$reqs = Installer::requirements();
$detected = Installer::detectUrl();
$rewrite = (function_exists('apache_get_modules') && in_array('mod_rewrite', apache_get_modules(), true)) || getenv('HTTP_MOD_REWRITE') === 'On';
$v = fn($k, $d = '') => htmlspecialchars((string)($_POST[$k] ?? $d), ENT_QUOTES);
$stepsNav = ['1' => 'Requirements', '2' => 'Database', '3' => 'Platform', '4' => 'Done'];
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Install Constituent</title>
  <link rel="icon" href="assets/img/favicon.svg" type="image/svg+xml">
  <link rel="stylesheet" href="assets/css/app.css">
  <style>
    .install{max-width:640px;margin:0 auto;padding:48px 16px;display:flex;flex-direction:column;gap:22px}
    .wizard{display:flex;gap:6px}.wizard span{flex:1;font-size:12px;font-weight:600;color:var(--faint);padding-top:10px;border-top:3px solid var(--line)}
    .wizard span.on{color:var(--ink);border-color:var(--ink)}.wizard span.done{color:var(--accent-ink);border-color:var(--accent)}
    .req{display:flex;justify-content:space-between;gap:12px;padding:10px 0;border-bottom:1px solid var(--line);font-size:14px}
    .req:last-child{border:0}.req b{font-weight:600}.ok{color:var(--accent-ink)}.bad{color:var(--neg)}.opt{color:var(--warn)}
    pre{white-space:pre-wrap;font-size:12px;background:var(--inset);padding:12px;border-radius:10px}
  </style>
</head>
<body>
<main class="install">
  <div class="row"><span class="brand"><span class="brand__mark"><svg viewBox="0 0 32 32"><rect width="32" height="32" rx="9" fill="#111"/><path d="M9 11.5a3 3 0 0 1 3-3h8a3 3 0 0 1 3 3v6a3 3 0 0 1-3 3h-4.5L11 24v-3.6A3 3 0 0 1 9 17.5z" fill="none" stroke="#fff" stroke-width="2" stroke-linejoin="round"/><path d="M13 16.5v-1.5M16 16.5v-4M19 16.5v-2.5" stroke="#5f8f6e" stroke-width="2" stroke-linecap="round"/></svg></span><span class="brand__name">Constituent</span></span></div>

  <?php if ($step !== 'installed'): ?>
    <div class="wizard"><?php foreach ($stepsNav as $k => $l): ?><span class="<?= $k === $step ? 'on' : ((int)$k < (int)$step ? 'done' : '') ?>"><?= $k ?> · <?= $l ?></span><?php endforeach; ?></div>
  <?php endif; ?>

  <?php if ($error): ?><div class="flash flash--error"><?= icon('alert') ?><span><pre style="background:none;padding:0;margin:0"><?= htmlspecialchars($error) ?></pre></span></div><?php endif; ?>

  <?php if ($step === 'installed'): ?>
    <div class="card stack">
      <h1>Already installed</h1>
      <p class="muted">Constituent is set up. For safety this wizard is disabled while <code>config.php</code> exists. You may delete <code>install.php</code> from your server.</p>
      <a class="btn btn--primary" href="./">Go to the app</a>
    </div>

  <?php elseif ($step === '1'): ?>
    <div class="card stack">
      <div><h1>Welcome</h1><p class="muted" style="margin-top:6px">Let’s set up your customer feedback platform. This takes about two minutes.</p></div>
      <div>
        <?php foreach ($reqs as [$label, $ok, $detail, $required]): ?>
          <div class="req"><b><?= htmlspecialchars($label) ?></b><span class="<?= $ok ? 'ok' : ($required ? 'bad' : 'opt') ?>"><?= $ok ? '✓ ' : ($required ? '✕ ' : '• ') ?><?= htmlspecialchars($detail) ?></span></div>
        <?php endforeach; ?>
      </div>
      <?php if (Installer::requirementsMet()): ?>
        <a class="btn btn--primary btn--lg" href="install.php?step=2">Continue</a>
      <?php else: ?>
        <p class="bad">Please fix the required items above, then reload this page.</p>
      <?php endif; ?>
    </div>

  <?php elseif ($step === '2'): ?>
    <form class="card stack" method="post" action="install.php?step=2">
      <input type="hidden" name="_csrf" value="<?= $token ?>">
      <div><h1>Database</h1><p class="muted" style="margin-top:6px">Create an empty MySQL or MariaDB database and a user for it in your hosting panel, then enter the details.</p></div>
      <div class="grid g-2 g-tight">
        <label class="field"><span>Host</span><input class="input" name="host" value="<?= $v('host', 'localhost') ?>" required></label>
        <label class="field"><span>Port</span><input class="input" name="port" value="<?= $v('port', '3306') ?>"></label>
        <label class="field"><span>Database name</span><input class="input" name="name" value="<?= $v('name') ?>" required></label>
        <label class="field"><span>Table prefix</span><input class="input" name="prefix" value="<?= $v('prefix', 'cn_') ?>"></label>
        <label class="field"><span>Username</span><input class="input" name="user" value="<?= $v('user') ?>" required autocomplete="off"></label>
        <label class="field"><span>Password</span><input class="input" type="password" name="pass" autocomplete="new-password"></label>
      </div>
      <button class="btn btn--primary btn--lg">Test connection & continue</button>
    </form>

  <?php elseif ($step === '3'): ?>
    <form class="card stack" method="post" action="install.php?step=3">
      <input type="hidden" name="_csrf" value="<?= $token ?>">
      <div><h1>Your platform</h1><p class="muted" style="margin-top:6px">Name it (it’s white-label), and create the admin login that controls the whole instance.</p></div>
      <div class="grid g-2 g-tight">
        <label class="field"><span>Product name</span><input class="input" name="app_name" value="<?= $v('app_name', 'Constituent') ?>" required></label>
        <label class="field"><span>Default timezone</span><select class="input" name="timezone"><?php foreach (DateTimeZone::listIdentifiers() as $tz): ?><option <?= ($_POST['timezone'] ?? 'America/Los_Angeles') === $tz ? 'selected' : '' ?>><?= $tz ?></option><?php endforeach; ?></select></label>
      </div>
      <label class="field"><span>Site URL</span><input class="input" name="url" value="<?= $v('url', $detected) ?>" required><small class="help">Where this app lives, without a trailing slash. Use https in production.</small></label>
      <label class="check"><input type="checkbox" name="pretty_urls" value="1" <?= ($post ? !empty($_POST['pretty_urls']) : $rewrite) ? 'checked' : '' ?>><span>Pretty URLs (<code>/s/abc123</code>) — needs Apache mod_rewrite or the nginx rule in <code>.htaccess</code>. Leave off if unsure.</span></label>
      <hr class="divider">
      <h3>Admin account</h3>
      <div class="grid g-2 g-tight">
        <label class="field"><span>Your name</span><input class="input" name="admin_name" value="<?= $v('admin_name') ?>" required></label>
        <label class="field"><span>Email</span><input class="input" type="email" name="admin_email" value="<?= $v('admin_email') ?>" required></label>
        <label class="field"><span>Password</span><input class="input" type="password" name="admin_password" minlength="8" required autocomplete="new-password"></label>
      </div>
      <label class="check"><input type="checkbox" name="demo" value="1" <?= $post ? (!empty($_POST['demo']) ? 'checked' : '') : 'checked' ?>><span>Add a demo business with sample feedback (Sunrise Coffee Co.) so you can explore right away. Delete it anytime.</span></label>
      <button class="btn btn--primary btn--lg">Install Constituent</button>
    </form>

  <?php elseif ($step === '4' && !empty($done)): ?>
    <div class="card stack">
      <div class="thanks__check"><?= icon('check') ?></div>
      <h1>You’re all set</h1>
      <p class="muted">Constituent is installed. Sign in with <strong><?= htmlspecialchars($done['email']) ?></strong> to add your first business.</p>
      <?php if ($done['demo']): ?><p class="small">Demo business login: <code>owner@demo.test</code> / <code>demo1234</code></p><?php endif; ?>
      <div class="flash flash--info"><?= icon('shield') ?><span>For security, delete <code>install.php</code> from your server now.</span></div>
      <a class="btn btn--primary btn--lg" href="<?= htmlspecialchars($done['url'] . ($done['pretty'] ? '/login' : '/index.php?r=login')) ?>">Sign in</a>
    </div>
  <?php else: ?>
    <div class="card stack"><p>Start the installer from the beginning.</p><a class="btn btn--primary" href="install.php">Start</a></div>
  <?php endif; ?>
</main>
</body>
</html>
