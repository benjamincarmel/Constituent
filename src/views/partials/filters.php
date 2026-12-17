<?php
/** Range + survey filter (auto-submits). Expects $range, $sid, $surveys, $route. */
use App\DashboardController;
?>
<form class="filters" method="get" action="<?= url($route) ?>" data-autosubmit>
  <?php if (!config('app.pretty_urls', true)): ?><input type="hidden" name="r" value="<?= e($route) ?>"><?php endif; ?>
  <div class="selectwrap"><?= icon('clock', 'i i--sm') ?>
    <select name="range" aria-label="Date range">
      <?php foreach (DashboardController::RANGES as $k => $label): ?>
        <option value="<?= e($k) ?>" <?= $range === (string)$k ? 'selected' : '' ?>><?= e($label) ?></option>
      <?php endforeach; ?>
    </select>
  </div>
  <?php if ($surveys): ?>
    <div class="selectwrap"><?= icon('survey', 'i i--sm') ?>
      <select name="survey" aria-label="Survey">
        <option value="">All surveys</option>
        <?php foreach ($surveys as $s): ?>
          <option value="<?= (int)$s['id'] ?>" <?= $sid === (int)$s['id'] ? 'selected' : '' ?>><?= e($s['title']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
  <?php endif; ?>
</form>
