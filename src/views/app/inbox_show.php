<?php
/** Single feedback: answers, sentiment analysis, status/tags, timeline, reply, customer history. */
use App\QuestionTypes;
use App\InboxController;
$b = App\Auth::business();
$meta = json_decode((string)$r['meta'], true) ?: [];
$age = time() - strtotime($r['created_at'] . ' UTC');
$openNeg = in_array($r['status'], ['new', 'progress'], true) && ($r['sentiment_label'] === 'negative' || $r['consent_contact']);
$renderAnswer = function (array $q, $v): string {
    if ($v === null) return '<span class="muted">—</span>';
    switch ($q['type']) {
        case 'csat': return '<span class="big-emoji">' . (QuestionTypes::FACES[(int)$v] ?? '') . '</span> ' . (int)$v . '/5';
        case 'rating': return stars((float)$v) . ' ' . (int)$v . '/5';
        case 'ces': return (int)$v . '/5 · ' . e(QuestionTypes::CES_LABELS[(int)$v] ?? '');
        case 'thumbs': return (int)$v === 2 ? '👍 Yes' : '👎 No';
        case 'nps': return '<span class="score score--' . nps_group((int)$v) . '">' . (int)$v . '</span> ' . ucfirst((string)nps_group((int)$v));
        case 'multi': return e(implode(', ', (array)$v));
        default: return nl2br(e(is_array($v) ? implode(', ', $v) : $v));
    }
};
?>
<div class="page-head">
  <div>
    <a class="back" href="<?= url('app/inbox') ?>"><?= icon('back', 'i i--sm') ?> Inbox</a>
    <h1 class="row"><?= e($r['name'] ?: ($r['email'] ?: 'Anonymous customer')) ?> <?= sentiment_badge($r['sentiment_label']) ?></h1>
    <p class="muted"><?= e($r['survey_title']) ?> · <?= e(fmt_date($r['created_at'])) ?> · via <?= e($r['channel']) ?><?= $r['source'] ? ' / ' . e($r['source']) : '' ?></p>
  </div>
  <div class="row">
    <?php if ($prev): ?><a class="btn btn--icon" href="<?= url('app/inbox/' . $prev) ?>" title="Newer"><?= icon('up') ?></a><?php endif; ?>
    <?php if ($next): ?><a class="btn btn--icon" href="<?= url('app/inbox/' . $next) ?>" title="Older"><?= icon('down') ?></a><?php endif; ?>
  </div>
</div>

<?php if ($openNeg): $left = 86400 - $age; ?>
  <div class="flash <?= $left < 0 ? 'flash--error' : 'flash--info' ?>"><?= icon('clock') ?>
    <span><?= $r['consent_contact'] ? 'This customer asked you to reach out. ' : '' ?><?= $left < 0 ? 'The 24-hour response window has passed — a quick, personal reply can still win them back.' : 'Reply within ' . max(1, floor($left / 3600)) . ' hours to recover the relationship.' ?></span></div>
<?php endif; ?>

<div class="detail">
  <div class="stack">
    <div class="card">
      <?php if ($r['quote']): ?><blockquote class="bigquote">“<?= e($r['quote']) ?>”</blockquote><?php endif; ?>
      <dl class="answers">
        <?php foreach ($questions as $q): if ($q['type'] === 'statement' || (!array_key_exists((int)$q['id'], $answers) && $q['archived'])) continue; ?>
          <div><dt><?= e($q['label']) ?><?= $q['archived'] ? ' <small class="muted">(removed question)</small>' : '' ?></dt>
            <dd><?= $renderAnswer($q, $answers[(int)$q['id']] ?? null) ?></dd></div>
        <?php endforeach; ?>
      </dl>
      <?php if (!$r['completed']): ?><p class="muted small"><?= icon('bolt', 'i i--xs') ?> Score captured with one click — the customer didn’t add a comment.</p><?php endif; ?>
    </div>

    <div class="card">
      <div class="card__head"><div><h3>Sentiment analysis</h3><p class="muted small">Scored automatically from the customer’s words and score</p></div></div>
      <div class="sentmeter">
        <div class="sentmeter__bar"><span style="left:<?= $r['sentiment'] !== null ? round(((float)$r['sentiment'] + 1) * 50) : 50 ?>%"></span></div>
        <div class="sentmeter__labels"><span>Negative</span><span>Neutral</span><span>Positive</span></div>
      </div>
      <div class="row row--wrap">
        <span class="stat"><strong><?= $r['sentiment'] !== null ? (int)round(((float)$r['sentiment'] + 1) * 50) : '—' ?></strong><small>/100 sentiment</small></span>
        <?php if ($themes): ?><span class="muted small">Themes:</span><?php foreach ($themes as $t): ?><span class="chip"><?= e($t) ?></span><?php endforeach; ?><?php endif; ?>
        <?php if (!empty($analysis['hits'])): ?><span class="muted small">Signals:</span><?php foreach (array_slice($analysis['hits'], 0, 8) as $h): ?><span class="chip chip--soft"><?= e($h) ?></span><?php endforeach; ?><?php endif; ?>
      </div>
    </div>

    <div class="card">
      <div class="card__head"><div><h3>Activity</h3></div></div>
      <ul class="timeline">
        <li><span class="dot"></span><div><strong>Feedback received</strong><span class="muted small"> · <?= e(fmt_date($r['created_at'])) ?></span></div></li>
        <?php foreach ($notes as $n): ?>
          <li class="timeline--<?= e($n['kind']) ?>"><span class="dot"></span><div>
            <strong><?= e($n['user_name'] ?: 'Team') ?></strong> <span class="muted small"><?= $n['kind'] === 'reply' ? 'replied to the customer' : ($n['kind'] === 'status' ? '' : 'added a note') ?> · <?= e(time_ago($n['created_at'])) ?></span>
            <div class="<?= $n['kind'] === 'status' ? 'muted small' : 'note' ?>"><?= nl2br(e($n['body'])) ?></div></div></li>
        <?php endforeach; ?>
      </ul>
      <form method="post" action="<?= url('app/inbox/' . $r['id'] . '/note') ?>" class="composer">
        <?= csrf_field() ?>
        <textarea class="input" name="body" rows="2" placeholder="Add an internal note for your team…" required></textarea>
        <button class="btn btn--ghost btn--sm">Add note</button>
      </form>
    </div>

    <?php if ($r['email']): ?>
      <div class="card" id="reply">
        <div class="card__head"><div><h3><?= icon('reply', 'i i--sm') ?> Reply to <?= e($r['name'] ?: $r['email']) ?></h3><p class="muted small">Sends from your workspace with replies going to you. Marks this feedback resolved.</p></div></div>
        <form method="post" action="<?= url('app/inbox/' . $r['id'] . '/reply') ?>" class="stack">
          <?= csrf_field() ?>
          <input class="input" name="subject" value="Thanks for your feedback, <?= e(explode(' ', $r['name'] ?: 'there')[0]) ?>">
          <textarea class="input" name="body" rows="6" required><?= e($r['sentiment_label'] === 'negative'
            ? "Hi " . explode(' ', $r['name'] ?: 'there')[0] . ",\n\nThank you for telling us about your visit — I'm sorry we fell short. I'd love to make it right.\n\n"
            : "Hi " . explode(' ', $r['name'] ?: 'there')[0] . ",\n\nThank you so much for your kind words — they made our day.\n\n") ?></textarea>
          <div class="row row--end"><button class="btn btn--primary"><?= icon('mail') ?> Send reply</button></div>
        </form>
      </div>
    <?php endif; ?>
  </div>

  <aside class="stack">
    <div class="card stack">
      <form method="post" action="<?= url('app/inbox/' . $r['id'] . '/update') ?>" class="stack">
        <?= csrf_field() ?>
        <div class="field"><span>Status</span>
          <div class="seg seg--stack">
            <?php foreach (InboxController::STATUSES as $k => $l): ?>
              <label><input type="radio" name="status" value="<?= $k ?>" <?= $r['status'] === $k ? 'checked' : '' ?> onchange="this.form.submit()"><span><?= $l ?></span></label>
            <?php endforeach; ?>
          </div>
        </div>
      </form>
      <div class="row">
        <form method="post" action="<?= url('app/inbox/' . $r['id'] . '/update') ?>"><?= csrf_field() ?><input type="hidden" name="toggle" value="starred"><button class="btn btn--ghost btn--sm"><?= $r['starred'] ? '★ Starred' : '☆ Star' ?></button></form>
        <form method="post" action="<?= url('app/inbox/' . $r['id'] . '/update') ?>"><?= csrf_field() ?><input type="hidden" name="toggle" value="featured">
          <button class="btn btn--sm <?= $r['featured'] ? 'btn--accent' : 'btn--ghost' ?>" <?= !$r['consent_testimonial'] && !$r['featured'] ? 'disabled title="No permission to publish"' : '' ?>><?= icon('quote') ?> <?= $r['featured'] ? 'On wall' : 'Feature' ?></button></form>
      </div>
    </div>

    <div class="card stack">
      <h3>Tags</h3>
      <form method="post" action="<?= url('app/inbox/' . $r['id'] . '/update') ?>" class="tagpick">
        <?= csrf_field() ?><input type="hidden" name="tags_submitted" value="1">
        <?php foreach ($tags as $t): ?>
          <label class="tagpick__item" style="--c:<?= e(safe_color($t['color'])) ?>"><input type="checkbox" name="tags[]" value="<?= (int)$t['id'] ?>" <?= in_array((int)$t['id'], $active, true) ? 'checked' : '' ?> onchange="this.form.submit()"><span><?= e($t['name']) ?></span></label>
        <?php endforeach; ?>
      </form>
      <form method="post" action="<?= url('app/settings/tags') ?>" class="row"><?= csrf_field() ?><input class="input input--sm" name="name" placeholder="New tag" maxlength="40"><button class="btn btn--ghost btn--sm"><?= icon('plus') ?></button></form>
    </div>

    <div class="card stack">
      <h3>Customer</h3>
      <dl class="kv">
        <div><dt>Name</dt><dd><?= e($r['name'] ?: '—') ?></dd></div>
        <div><dt>Email</dt><dd><?= $r['email'] ? '<a href="mailto:' . e($r['email']) . '">' . e($r['email']) . '</a>' : '—' ?></dd></div>
        <div><dt>Phone</dt><dd><?= $r['phone'] ? '<a href="tel:' . e($r['phone']) . '">' . e($r['phone']) . '</a>' : '—' ?></dd></div>
        <div><dt>Follow-up</dt><dd><?= $r['consent_contact'] ? '<span class="chip chip--warn">Requested</span>' : 'Not requested' ?></dd></div>
        <div><dt>Quote OK</dt><dd><?= $r['consent_testimonial'] ? 'Yes' : 'No' ?></dd></div>
        <?php if ($r['customer_ref']): ?><div><dt>Reference</dt><dd class="mono"><?= e($r['customer_ref']) ?></dd></div><?php endif; ?>
        <?php foreach ($meta as $k => $v): ?><div><dt><?= e(ucfirst($k)) ?></dt><dd><?= e($v) ?></dd></div><?php endforeach; ?>
        <?php if ($r['duration_sec']): ?><div><dt>Time taken</dt><dd><?= (int)$r['duration_sec'] ?>s</dd></div><?php endif; ?>
      </dl>
    </div>

    <?php if ($history): ?>
      <div class="card stack">
        <h3>Previous feedback <span class="muted small">(<?= count($history) ?>)</span></h3>
        <ul class="mini-list">
          <?php foreach ($history as $h): ?>
            <li><a href="<?= url('app/inbox/' . $h['id']) ?>"><?= sentiment_badge($h['sentiment_label']) ?> <span class="muted small"><?= e(fmt_date($h['created_at'], 'M j, Y')) ?></span>
              <span class="small"><?= e(str_limit($h['quote'] ?: $h['survey_title'], 70)) ?></span></a></li>
          <?php endforeach; ?>
        </ul>
        <a class="small" href="<?= url('app/inbox', ['email' => $r['email'], 'status' => 'all']) ?>">See all from this customer</a>
      </div>
    <?php endif; ?>

    <?php if (App\Auth::isOwner()): ?>
      <form method="post" action="<?= url('app/inbox/' . $r['id'] . '/delete') ?>" data-confirm="Delete this feedback permanently?"><?= csrf_field() ?>
        <button class="btn btn--ghost btn--sm btn--danger-text"><?= icon('trash') ?> Delete feedback</button></form>
    <?php endif; ?>
  </aside>
</div>
