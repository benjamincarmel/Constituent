<?php
/** Platform logo mark + name (white-label: admin can upload a logo in Admin → Settings). */
$logo = setting('logo_path');
?>
<a class="brand" href="<?= url('') ?>">
  <?php if ($logo): ?>
    <img src="<?= e(upload_url($logo)) ?>" alt="" class="brand__img">
  <?php else: ?>
    <span class="brand__mark" aria-hidden="true">
      <svg viewBox="0 0 32 32"><rect width="32" height="32" rx="9" fill="#111"/><path d="M9 11.5a3 3 0 0 1 3-3h8a3 3 0 0 1 3 3v6a3 3 0 0 1-3 3h-4.5L11 24v-3.6A3 3 0 0 1 9 17.5z" fill="none" stroke="#fff" stroke-width="2" stroke-linejoin="round"/><path d="M13 16.5v-1.5M16 16.5v-4M19 16.5v-2.5" stroke="var(--accent)" stroke-width="2" stroke-linecap="round"/></svg>
    </span>
  <?php endif; ?>
  <span class="brand__name"><?= e(setting('app_name', 'Constituent')) ?></span>
</a>
