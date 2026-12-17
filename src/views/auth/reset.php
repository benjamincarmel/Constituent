<h1 class="auth__title">Choose a new password</h1>
<form method="post" action="<?= url('reset/' . $token) ?>" class="stack">
  <?= csrf_field() ?>
  <label class="field"><span>New password</span><input class="input" type="password" name="password" minlength="8" autocomplete="new-password" required autofocus></label>
  <button class="btn btn--primary btn--block btn--lg">Update password</button>
</form>
