<h1 class="auth__title">Reset your password</h1>
<p class="muted auth__sub">We’ll email you a secure link.</p>
<form method="post" action="<?= url('forgot') ?>" class="stack">
  <?= csrf_field() ?>
  <label class="field"><span>Email</span><input class="input" type="email" name="email" required autofocus></label>
  <button class="btn btn--primary btn--block btn--lg">Send reset link</button>
</form>
<p class="center small"><a href="<?= url('login') ?>">Back to sign in</a></p>
