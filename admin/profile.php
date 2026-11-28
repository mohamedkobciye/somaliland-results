<?php
declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';
$u = require_login();

if (is_post()) {
    csrf_verify();
    $cur = (string)($_POST['current'] ?? ''); $new = (string)($_POST['new'] ?? ''); $conf = (string)($_POST['confirm'] ?? '');
    $row = db_one('SELECT password_hash FROM users WHERE id = ?', [$u['id']]);
    if (!password_verify($cur, $row['password_hash'])) { flash('err', 'Current password is incorrect.'); }
    elseif ($new !== $conf) { flash('err', 'New password and confirmation do not match.'); }
    elseif ($new === $cur) { flash('err', 'Choose a password different from the current one.'); }
    elseif (($pe = password_policy_error($new)) !== null) { flash('err', $pe); }
    else {
        db_exec('UPDATE users SET password_hash = ?, must_change_pw = 0 WHERE id = ?', [password_hash($new, PASSWORD_DEFAULT), $u['id']]);
        session_regenerate_id(true);
        audit('password_changed', 'user', $u['id']);
        flash('ok', 'Password changed successfully.');
        redirect('admin/index.php');
    }
    redirect('admin/profile.php');
}
admin_header('Change password');
?>
<div class="row"><div class="col-lg-5">
  <div class="panel"><div class="panel-h">Account security</div><div class="panel-b">
    <form method="post" autocomplete="off"><?= csrf_field() ?>
      <div class="mb-3"><label class="form-label">Current password</label><input type="password" name="current" class="form-control" required autocomplete="current-password"></div>
      <div class="mb-3"><label class="form-label">New password</label><input type="password" name="new" class="form-control" required minlength="<?= (int)cfg('security.min_password_length') ?>" autocomplete="new-password">
        <div class="form-text">At least <?= (int)cfg('security.min_password_length') ?> characters with letters and numbers.</div></div>
      <div class="mb-3"><label class="form-label">Confirm new password</label><input type="password" name="confirm" class="form-control" required autocomplete="new-password"></div>
      <button class="btn btn-navy">Update password</button>
    </form>
  </div></div>
</div></div>
<?php admin_footer();
