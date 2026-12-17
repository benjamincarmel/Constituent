<?php /* Centered card layout for sign in, reset, errors. */ ?>
<!doctype html>
<html lang="en">
<head><?php include __DIR__ . '/../partials/head.php'; ?></head>
<body class="authpage">
  <div class="auth">
    <div class="auth__brand"><?php include __DIR__ . '/../partials/brand.php'; ?></div>
    <div class="auth__card">
      <?php include __DIR__ . '/../partials/flash.php'; ?>
      <?= $content ?>
    </div>
    <p class="auth__foot muted small"><?= e(setting('footer_text') ?: setting('tagline')) ?></p>
  </div>
  <script src="<?= asset('js/app.js') ?>"></script>
</body>
</html>
