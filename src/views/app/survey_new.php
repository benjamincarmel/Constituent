<div class="page-head">
  <div><a class="back" href="<?= url('app/surveys') ?>"><?= icon('back', 'i i--sm') ?> Surveys</a><h1>New survey</h1>
  <p class="muted">The best feedback forms have <strong>one score</strong> and <strong>one “why”</strong>. Pick a starting point.</p></div>
</div>
<form method="post" action="<?= url('app/surveys/new') ?>">
  <?= csrf_field() ?>
  <div class="card stack">
    <label class="field"><span>Survey name <small class="muted">(only you see this)</small></span>
      <input class="input input--lg" name="title" placeholder="e.g. After-visit check-in" maxlength="190"></label>
  </div>
  <div class="tpl-grid">
    <?php $first = true; foreach ($templates as $key => $t): ?>
      <label class="tpl">
        <input type="radio" name="template" value="<?= e($key) ?>" <?= $first ? 'checked' : '' ?>>
        <span class="tpl__card">
          <span class="tpl__icon"><?= icon($t['icon']) ?></span>
          <strong><?= e($t['name']) ?></strong>
          <span class="muted small"><?= e($t['blurb']) ?></span>
          <?php if ($t['questions']): ?>
            <span class="tpl__qs">
              <?php foreach ($t['questions'] as $q): ?>
                <span><?= icon(App\QuestionTypes::TYPES[$q['type']]['icon'], 'i i--xs') ?> <?= e(str_limit($q['label'], 52)) ?><?php if (isset($q['show_min'])): ?> <em>if <?= (int)$q['show_min'] ?>–<?= (int)$q['show_max'] ?></em><?php endif; ?></span>
              <?php endforeach; ?>
            </span>
          <?php endif; ?>
          <span class="tpl__best"><?= icon('pin', 'i i--xs') ?> Best for: <?= e($t['best']) ?></span>
        </span>
      </label>
    <?php $first = false; endforeach; ?>
  </div>
  <div class="row row--end"><button class="btn btn--primary btn--lg">Create survey <?= icon('chevron') ?></button></div>
</form>
