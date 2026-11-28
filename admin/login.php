<?php
declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';

if (current_user()) { redirect('admin/index.php'); }
$error = null; $username = '';
if (is_post()) {
    csrf_verify();
    $username = post_str('username', 50);
    [$ok, $msg] = login_attempt($username, (string)($_POST['password'] ?? ''));
    if ($ok) { backup_maybe_auto(); redirect('admin/index.php'); }
    $error = $msg;
}
page_head('Administrator sign in');
?>
<div class="login-wrap">
  <div class="login-card">
    <div class="text-center mb-4">
      <img src="<?= e(asset('img/logo.png')) ?>" alt="" width="76" height="76">
      <h1 class="h5 mt-3 mb-0 text-navy fw-bold"><?= e(cfg('app.name')) ?></h1>
      <div class="text-muted small"><?= e(cfg('app.ministry')) ?> &middot; Staff sign in</div>
    </div>
    <?= flash_render() ?>
    <?php if ($error): ?><div class="alert alert-danger py-2"><?= e($error) ?></div><?php endif; ?>
    <form method="post" autocomplete="off">
      <?= csrf_field() ?>
      <div class="mb-3"><label class="form-label" for="u">Username</label>
        <input class="form-control" id="u" name="username" value="<?= e($username) ?>" required autofocus maxlength="50"></div>
      <div class="mb-3"><label class="form-label" for="p">Password</label>
        <input class="form-control" id="p" type="password" name="password" required autocomplete="current-password"></div>
      <button class="btn btn-navy w-100 btn-lg" type="submit"><i class="bi bi-shield-lock"></i> Sign in</button>
    </form>
    <div class="text-center mt-3"><a class="small" href="<?= e(url('index.php')) ?>">&larr; Public results portal</a></div>
  </div>
</div>
<?php page_foot();
