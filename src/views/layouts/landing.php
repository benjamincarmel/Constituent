<?php /* Marketing landing page layout (logged-out "/"). */ ?>
<!doctype html>
<html lang="en">
<head><?php include __DIR__ . '/../partials/head.php'; ?></head>
<body class="landing">
  <header class="lnav">
    <?php include __DIR__ . '/../partials/brand.php'; ?>
    <nav>
      <a href="#how">How it works</a>
      <a href="#features">Features</a>
      <a class="btn btn--ghost btn--sm" href="<?= url('login') ?>">Sign in</a>
      <?php if (setting('allow_signup') === '1'): ?><a class="btn btn--primary btn--sm" href="<?= url('register') ?>">Get started</a><?php endif; ?>
    </nav>
  </header>
  <?= $content ?>
  <footer class="lfoot">
    <?php include __DIR__ . '/../partials/brand.php'; ?>
    <span class="muted small"><?= e(setting('footer_text') ?: '© ' . date('Y') . ' ' . setting('app_name')) ?></span>
  </footer>
  <script src="<?= asset('js/app.js') ?>"></script>
</body>
</html>
