<div class="center">
  <div class="errcode"><?= (int)$code ?></div>
  <h1 class="auth__title"><?= $code === 404 ? 'Page not found' : ($code === 403 ? 'Not allowed' : 'Something went wrong') ?></h1>
  <p class="muted"><?= e($message) ?></p>
  <p><a class="btn btn--ghost" href="<?= url('') ?>">Go home</a></p>
</div>
