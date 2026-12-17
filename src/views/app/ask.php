<?php /** "Ask your feedback" — plain-English questions answered from real responses, with evidence. */ ?>
<div class="ask">
  <div class="ask__hero">
    <span class="ask__icon"><?= icon('sparkle') ?></span>
    <h1>Ask your feedback</h1>
    <p class="muted">Skip the spreadsheets. Ask a question and get an answer backed by what customers actually said.</p>
    <form method="get" action="<?= url('app/ask') ?>" class="ask__form">
      <?php if (!config('app.pretty_urls', true)): ?><input type="hidden" name="r" value="app/ask"><?php endif; ?>
      <input class="input input--lg" name="q" value="<?= e($q) ?>" placeholder="e.g. What are people saying about wait times this month?" autofocus>
      <button class="btn btn--primary btn--lg"><?= icon('chevron') ?><span class="sr-only">Ask</span></button>
    </form>
    <div class="ask__examples">
      <?php foreach ($examples as $ex): ?><a href="<?= url('app/ask', ['q' => $ex]) ?>" class="chip chip--soft"><?= e($ex) ?></a><?php endforeach; ?>
    </div>
  </div>

  <?php if ($result): ?>
    <div class="card answer">
      <div class="answer__q"><span class="avatar avatar--sm"><?= e(initials(App\Auth::user()['name'])) ?></span><p><?= e($result['question']) ?></p></div>
      <div class="answer__a">
        <span class="ask__icon ask__icon--sm"><?= icon('sparkle') ?></span>
        <div class="stack">
          <?php foreach ($result['answer'] as $line): ?><p><?= e($line) ?></p><?php endforeach; ?>
          <?php if ($result['stats']['responses'] > 0): ?>
            <div class="statrow statrow--inline">
              <div><strong><?= number($result['stats']['responses']) ?></strong><span>responses</span></div>
              <div><strong><?= $result['stats']['sentiment_index'] ?? '—' ?></strong><span>sentiment</span></div>
              <div><strong><?= $result['stats']['rating'] !== null ? number_format($result['stats']['rating'], 1) : '—' ?></strong><span>avg rating</span></div>
              <div><strong><?= $result['stats']['nps'] ?? '—' ?></strong><span>NPS</span></div>
            </div>
          <?php endif; ?>
        </div>
      </div>
      <?php if ($result['quotes']): ?>
        <h3 class="answer__h">Evidence</h3>
        <div class="quotes">
          <?php foreach ($result['quotes'] as $qq): ?>
            <a class="quote-card" href="<?= url('app/inbox/' . $qq['id']) ?>">
              <p>“<?= e(str_limit($qq['text'], 220)) ?>”</p>
              <span class="row"><?= sentiment_badge($qq['sentiment_label']) ?><span class="muted small"><?= e($qq['name'] ?: 'Anonymous') ?> · <?= e(time_ago($qq['created_at'])) ?></span></span>
            </a>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
      <?php if ($result['search'] !== '' || $result['sentiment']): ?>
        <a class="btn btn--ghost btn--sm" href="<?= url('app/inbox', array_filter(['q' => $result['search'] ?: null, 'sentiment' => $result['sentiment']])) ?>"><?= icon('inbox') ?> Open these in the inbox</a>
      <?php endif; ?>
    </div>
  <?php endif; ?>
</div>
