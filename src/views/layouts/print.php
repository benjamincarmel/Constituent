<?php /* Print-optimised layout for reports and QR counter signs. */ ?>
<!doctype html>
<html lang="en">
<head><?php include __DIR__ . '/../partials/head.php'; ?></head>
<body class="printpage">
  <div class="printbar no-print">
    <a class="btn btn--ghost btn--sm" href="javascript:history.back()"><?= icon('back') ?> Back</a>
    <button class="btn btn--primary btn--sm" onclick="window.print()"><?= icon('printer') ?> Print or save as PDF</button>
  </div>
  <?= $content ?>
  <script src="<?= asset('js/charts.js') ?>"></script>
  <script src="<?= asset('js/app.js') ?>"></script>
</body>
</html>
