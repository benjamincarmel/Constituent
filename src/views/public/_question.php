<?php
/**
 * Renders one question's input. Expects $q (question row), $value (previous answer or null), $error.
 * TO ADD A TYPE: add a case below (and register it in App\QuestionTypes).
 */
use App\QuestionTypes;
$id = (int)$q['id'];
$name = 'q[' . $id . ']';
$req = $q['required'] ? 'required' : '';
$isChecked = fn($v) => $value !== null && (string)$value === (string)$v ? 'checked' : '';
?>
<?php switch ($q['type']):
  case 'nps': ?>
    <div class="scale scale--nps" role="radiogroup" aria-label="<?= e($q['label']) ?>">
      <?php for ($i = 0; $i <= 10; $i++): ?>
        <label class="scale__opt scale__opt--<?= $i <= 6 ? 'lo' : ($i <= 8 ? 'mid' : 'hi') ?>"><input type="radio" name="<?= $name ?>" value="<?= $i ?>" <?= $isChecked($i) ?> <?= $req ?> data-score><span><?= $i ?></span></label>
      <?php endfor; ?>
    </div>
    <div class="scale__ends"><span>Not likely</span><span>Extremely likely</span></div>
  <?php break;
  case 'csat': ?>
    <div class="faces" role="radiogroup" aria-label="<?= e($q['label']) ?>">
      <?php foreach (QuestionTypes::FACES as $i => $face): ?>
        <label class="faces__opt"><input type="radio" name="<?= $name ?>" value="<?= $i ?>" <?= $isChecked($i) ?> <?= $req ?> data-score>
          <span class="faces__emoji"><?= $face ?></span><small><?= ['', 'Awful', 'Poor', 'Okay', 'Good', 'Great'][$i] ?></small></label>
      <?php endforeach; ?>
    </div>
  <?php break;
  case 'rating': ?>
    <div class="starsin" role="radiogroup" aria-label="<?= e($q['label']) ?>">
      <?php for ($i = 5; $i >= 1; $i--): ?>
        <input type="radio" id="q<?= $id ?>s<?= $i ?>" name="<?= $name ?>" value="<?= $i ?>" <?= $isChecked($i) ?> <?= $req ?> data-score>
        <label for="q<?= $id ?>s<?= $i ?>" title="<?= $i ?> star<?= $i > 1 ? 's' : '' ?>">★</label>
      <?php endfor; ?>
    </div>
  <?php break;
  case 'ces': ?>
    <div class="scale scale--ces" role="radiogroup" aria-label="<?= e($q['label']) ?>">
      <?php foreach (QuestionTypes::CES_LABELS as $i => $l): ?>
        <label class="scale__opt"><input type="radio" name="<?= $name ?>" value="<?= $i ?>" <?= $isChecked($i) ?> <?= $req ?> data-score><span><?= $i ?></span></label>
      <?php endforeach; ?>
    </div>
    <div class="scale__ends"><span>Very difficult</span><span>Very easy</span></div>
  <?php break;
  case 'thumbs': ?>
    <div class="thumbs" role="radiogroup" aria-label="<?= e($q['label']) ?>">
      <label><input type="radio" name="<?= $name ?>" value="1" <?= $isChecked(1) ?> <?= $req ?> data-score><span>👎<small>No</small></span></label>
      <label><input type="radio" name="<?= $name ?>" value="2" <?= $isChecked(2) ?> <?= $req ?> data-score><span>👍<small>Yes</small></span></label>
    </div>
  <?php break;
  case 'yes_no': ?>
    <div class="choices choices--row">
      <?php foreach (['Yes', 'No'] as $o): ?><label class="choice"><input type="radio" name="<?= $name ?>" value="<?= $o ?>" <?= $isChecked($o) ?> <?= $req ?> data-autonext><span><?= $o ?></span></label><?php endforeach; ?>
    </div>
  <?php break;
  case 'single': ?>
    <div class="choices">
      <?php foreach ($q['options'] as $o): ?><label class="choice"><input type="radio" name="<?= $name ?>" value="<?= e($o) ?>" <?= $isChecked($o) ?> <?= $req ?> data-autonext><span><?= e($o) ?></span></label><?php endforeach; ?>
    </div>
  <?php break;
  case 'multi': ?>
    <div class="choices">
      <?php foreach ($q['options'] as $o): ?><label class="choice choice--multi"><input type="checkbox" name="<?= $name ?>[]" value="<?= e($o) ?>" <?= in_array($o, (array)$value, true) ? 'checked' : '' ?>><span><?= e($o) ?></span></label><?php endforeach; ?>
    </div>
  <?php break;
  case 'short_text': ?>
    <input class="input input--lg" name="<?= $name ?>" value="<?= e(is_string($value) ? $value : '') ?>" maxlength="500" <?= $req ?>>
  <?php break;
  case 'long_text': ?>
    <textarea class="input input--lg" name="<?= $name ?>" rows="4" maxlength="5000" placeholder="Type your answer…" <?= $req ?>><?= e(is_string($value) ? $value : '') ?></textarea>
  <?php break;
  default: /* statement — nothing to answer */ ?>
<?php endswitch; ?>
<?php if (!empty($error)): ?><p class="q__error"><?= e($error) ?></p><?php endif; ?>
