<?php
/**
 * One feedback item in a list. Expects $r (response row with survey_title),
 * optional $tags (array of tag rows), $selectable (bool) for bulk checkboxes.
 */
$score = '';
if ($r['nps'] !== null) $score = '<span class="score score--' . nps_group((int)$r['nps']) . '">' . (int)$r['nps'] . '</span>';
elseif ($r['rating'] !== null) $score = '<span class="score score--r' . (int)round($r['rating']) . '">' . number_format((float)$r['rating'], 1) . '</span>';
$overdue = in_array($r['status'], ['new', 'progress'], true) && $r['sentiment_label'] === 'negative' && strtotime($r['created_at'] . ' UTC') < time() - 86400;
?>
<div class="fb<?= $r['status'] === 'new' ? ' fb--new' : '' ?>">
  <?php if (!empty($selectable)): ?>
    <label class="fb__check"><input type="checkbox" name="ids[]" value="<?= (int)$r['id'] ?>" form="bulk" data-bulk></label>
  <?php endif; ?>
  <a class="fb__link" href="<?= url('app/inbox/' . $r['id']) ?>">
    <div class="fb__score"><?= $score ?: '<span class="score">–</span>' ?></div>
    <div class="fb__body">
      <div class="fb__top">
        <strong><?= e($r['name'] ?: ($r['email'] ?: 'Anonymous')) ?></strong>
        <?= sentiment_badge($r['sentiment_label']) ?>
        <?php if ($r['consent_contact']): ?><span class="chip chip--warn"><?= icon('flag', 'i i--xs') ?> Follow up</span><?php endif; ?>
        <?php if (!$r['completed']): ?><span class="chip">Score only</span><?php endif; ?>
        <?php if ($r['starred']): ?><span class="chip chip--star">★</span><?php endif; ?>
        <?php foreach ($tags ?? [] as $t): ?><span class="tag" style="--c:<?= e(safe_color($t['color'])) ?>"><?= e($t['name']) ?></span><?php endforeach; ?>
      </div>
      <p class="fb__quote"><?= $r['quote'] ? e(str_limit($r['quote'], 220)) : '<span class="muted">No comment left.</span>' ?></p>
      <div class="fb__meta">
        <span><?= e($r['survey_title']) ?></span>
        <?php if ($r['source']): ?><span>· <?= e($r['source']) ?></span><?php endif; ?>
        <?php foreach (array_slice(json_decode((string)$r['meta'], true) ?: [], 0, 3) as $k => $v): ?><span>· <?= e($k) ?>: <?= e($v) ?></span><?php endforeach; ?>
        <span>· <?= e(time_ago($r['created_at'])) ?></span>
        <?php if ($overdue): ?><span class="overdue"><?= icon('clock', 'i i--xs') ?> Over 24h</span><?php endif; ?>
      </div>
    </div>
    <span class="pill pill--<?= e($r['status']) ?>"><?= e(\App\InboxController::STATUSES[$r['status']] ?? $r['status']) ?></span>
  </a>
</div>
