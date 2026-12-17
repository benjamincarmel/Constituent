<?php
/**
 * Customer-facing layout (survey, thanks, wall). Uses the business's brand
 * colour as --accent. ?embed=1 removes chrome and the page background so it
 * sits cleanly inside an iframe or the floating widget.
 */
$embed = $embed ?? false;
$ogImage = url('og-image');
?>
<!doctype html>
<html lang="en">
<head><?php include __DIR__ . '/../partials/head.php'; ?>
  <script src="<?= asset('js/form.js') ?>" defer></script>
</head>
<body class="pub<?= $embed ? ' pub--embed' : '' ?><?= !empty($kiosk) ? ' pub--kiosk' : '' ?>">
  <?= $content ?>
  <?php if (!$embed): ?>
    <p class="pub__powered">Powered by <a href="<?= url('') ?>" target="_blank" rel="noopener"><?= e(setting('app_name', 'Constituent')) ?></a></p>
  <?php endif; ?>
</body>
</html>
