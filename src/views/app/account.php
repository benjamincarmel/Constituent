<div class="page-head"><div><h1>Your account</h1><p class="muted">Signed in as <?= e($user['email']) ?></p></div></div>
<form class="card stack narrow" method="post" action="<?= url('account') ?>">
  <?= csrf_field() ?>
  <div class="grid g-2 g-tight">
    <label class="field"><span>Name</span><input class="input" name="name" value="<?= e($user['name']) ?>" required></label>
    <label class="field"><span>Email</span><input class="input" type="email" name="email" value="<?= e($user['email']) ?>" required></label>
  </div>
  <hr class="divider">
  <h3>Change password</h3>
  <div class="grid g-2 g-tight">
    <label class="field"><span>Current password</span><input class="input" type="password" name="current_password" autocomplete="current-password"></label>
    <label class="field"><span>New password</span><input class="input" type="password" name="new_password" minlength="8" autocomplete="new-password"></label>
  </div>
  <div class="row row--end"><button class="btn btn--primary">Save changes</button></div>
</form>
