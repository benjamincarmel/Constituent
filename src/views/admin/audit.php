<div class="page-head"><div><h1>Audit log</h1><p class="muted">Every sign-in, change and export, newest first.</p></div></div>
<div class="card card--flush">
  <table class="table table--rows">
    <thead><tr><th>When</th><th>Who</th><th>Action</th><th>Detail</th><th>Business</th><th>IP</th></tr></thead>
    <tbody>
      <?php foreach ($rows as $a): ?>
        <tr><td class="muted small nowrap"><?= e(fmt_date($a['created_at'], 'M j, g:i a')) ?></td>
          <td><?= e($a['user_name'] ?: 'System') ?></td>
          <td><span class="mono small"><?= e($a['action']) ?></span></td>
          <td class="small"><?= e($a['detail']) ?></td>
          <td class="small"><?= $a['business_id'] && $a['business_name'] ? '<a href="' . url('admin/businesses/' . $a['business_id']) . '">' . e($a['business_name']) . '</a>' : '<span class="muted">—</span>' ?></td>
          <td class="mono small muted"><?= e($a['ip']) ?></td></tr>
      <?php endforeach; ?>
      <?php if (!$rows): ?><tr><td colspan="6" class="muted center">No activity yet.</td></tr><?php endif; ?>
    </tbody>
  </table>
</div>
<?php if ($pages > 1): ?>
  <nav class="pager">
    <?php if ($page > 1): ?><a class="btn btn--ghost btn--sm" href="<?= url('admin/audit', ['page' => $page - 1]) ?>">Newer</a><?php endif; ?>
    <span class="muted small">Page <?= $page ?> of <?= $pages ?></span>
    <?php if ($page < $pages): ?><a class="btn btn--ghost btn--sm" href="<?= url('admin/audit', ['page' => $page + 1]) ?>">Older</a><?php endif; ?>
  </nav>
<?php endif; ?>
