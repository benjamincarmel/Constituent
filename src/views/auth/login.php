<h1 class="auth__title">Welcome back</h1>
<p class="muted auth__sub">Sign in to see what your customers are saying.</p>
<form method="post" action="<?= url('login') ?>" class="stack">
  <?= csrf_field() ?>
  <label class="field">
    <span>Email</span>
    <input class="input" type="email" name="email" value="<?= e(old('email')) ?>" autocomplete="email" required autofocus>
  </label>
  <label class="field">
    <span class="row row--between">Password <a href="<?= url('forgot') ?>" class="small">Forgot?</a></span>
    <input class="input" type="password" name="password" autocomplete="current-password" required>
  </label>
  <button class="btn btn--primary btn--block btn--lg">Sign in</button>
</form>
<?php if (setting('allow_signup') === '1'): ?>
  <p class="center small muted">New here? <a href="<?= url('register') ?>">Create a workspace</a></p>
<?php endif; ?>
