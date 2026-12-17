<div class="page-head">
  <div><h1>Surveys</h1><p class="muted">Micro-surveys you send after a visit, order or appointment.</p></div>
  <a class="btn btn--primary" href="<?= url('app/surveys/new') ?>"><?= icon('plus') ?> New survey</a>
</div>

<?php if (!$surveys): ?>
  <div class="card empty">
    <?= icon('survey', 'i i--xl') ?>
    <h3>No surveys yet</h3>
    <p class="muted">Start with a 2-question template — it takes under a minute.</p>
    <a class="btn btn--primary" href="<?= url('app/surveys/new') ?>">Create your first survey</a>
  </div>
<?php else: ?>
  <div class="cards">
    <?php foreach ($surveys as $s):
      $st = $stats[(int)$s['id']] ?? null;
      $sentIdx = $st && $st['sentiment'] !== null ? (int)round(((float)$st['sentiment'] + 1) * 50) : null; ?>
      <article class="card survey-card">
        <div class="survey-card__top">
          <span class="pill pill--<?= e($s['status']) ?>"><?= e(ucfirst($s['status'])) ?></span>
          <details class="menu">
            <summary class="btn btn--icon btn--sm" aria-label="More"><?= icon('more') ?></summary>
            <div class="menu__pop">
              <a href="<?= url('s/' . $s['slug'], ['preview' => 1]) ?>" target="_blank"><?= icon('eye') ?> Preview</a>
              <?php foreach (['live' => 'Set live', 'draft' => 'Move to draft', 'closed' => 'Close'] as $k => $label): if ($k === $s['status']) continue; ?>
                <form method="post" action="<?= url('app/surveys/' . $s['id'] . '/status') ?>"><?= csrf_field() ?><input type="hidden" name="status" value="<?= $k ?>"><button><?= icon($k === 'live' ? 'bolt' : ($k === 'closed' ? 'x' : 'edit')) ?> <?= $label ?></button></form>
              <?php endforeach; ?>
              <form method="post" action="<?= url('app/surveys/' . $s['id'] . '/duplicate') ?>"><?= csrf_field() ?><button><?= icon('copy') ?> Duplicate</button></form>
              <?php if (App\Auth::isOwner()): ?>
                <form method="post" action="<?= url('app/surveys/' . $s['id'] . '/delete') ?>" data-confirm="Delete “<?= e($s['title']) ?>” and all <?= (int)$s['response_count'] ?> responses? This can’t be undone."><?= csrf_field() ?><button class="danger"><?= icon('trash') ?> Delete</button></form>
              <?php endif; ?>
            </div>
          </details>
        </div>
        <h3><a href="<?= url('app/surveys/' . $s['id'] . '/edit') ?>"><?= e($s['title']) ?></a></h3>
        <p class="muted small"><?= (int)($qcount[(int)$s['id']] ?? 0) ?> questions · <?= $s['mode'] === 'steps' ? 'One at a time' : 'Single page' ?> · last response <?= e(time_ago($s['last_response_at'])) ?></p>
        <div class="statrow">
          <div><strong><?= number($s['response_count']) ?></strong><span>Total</span></div>
          <div><strong><?= number($st['c'] ?? 0) ?></strong><span>30 days</span></div>
          <div><strong><?= $st && $st['rating'] !== null ? number_format((float)$st['rating'], 1) : '—' ?></strong><span>Avg rating</span></div>
          <div><strong><?= $sentIdx ?? '—' ?></strong><span>Sentiment</span></div>
        </div>
        <div class="row">
          <a class="btn btn--ghost btn--sm" href="<?= url('app/surveys/' . $s['id'] . '/edit') ?>"><?= icon('edit') ?> Edit</a>
          <a class="btn btn--ghost btn--sm" href="<?= url('app/surveys/' . $s['id'] . '/share') ?>"><?= icon('link') ?> Share</a>
          <a class="btn btn--ghost btn--sm" href="<?= url('app/insights', ['survey' => $s['id']]) ?>"><?= icon('chart') ?> Insights</a>
        </div>
      </article>
    <?php endforeach; ?>
  </div>
<?php endif; ?>
