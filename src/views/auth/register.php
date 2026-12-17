<h1 class="auth__title">Start listening</h1>
<p class="muted auth__sub">Create a feedback workspace for your business. An admin approves new workspaces.</p>
<form method="post" action="<?= url('register') ?>" class="stack">
  <?= csrf_field() ?>
  <label class="field"><span>Business name</span><input class="input" name="business" value="<?= e(old('business')) ?>" required></label>
  <label class="field"><span>Your name</span><input class="input" name="name" value="<?= e(old('name')) ?>" autocomplete="name" required></label>
  <label class="field"><span>Email</span><input class="input" type="email" name="email" value="<?= e(old('email')) ?>" autocomplete="email" required></label>
  <label class="field"><span>Password</span><input class="input" type="password" name="password" minlength="8" autocomplete="new-password" required><small class="help">At least 8 characters.</small></label>
  <button class="btn btn--primary btn--block btn--lg">Request access</button>
</form>
<p class="center small muted">Already have an account? <a href="<?= url('login') ?>">Sign in</a></p>
