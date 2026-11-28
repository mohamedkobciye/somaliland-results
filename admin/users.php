<?php
declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';
$me = require_perm('users');
$roles = ['super_admin', 'ministry_admin', 'regional_officer', 'school_officer'];
$editId = get_int('edit');

function gen_password(): string
{
    $chars = 'abcdefghjkmnpqrstuvwxyzABCDEFGHJKMNPQRSTUVWXYZ23456789';
    do { $p = ''; for ($i = 0; $i < 12; $i++) { $p .= $chars[random_int(0, strlen($chars) - 1)]; } } while (!preg_match('/\d/', $p) || !preg_match('/[A-Za-z]/', $p));
    return $p;
}

if (is_post()) {
    csrf_verify();
    $a = post_str('action', 12); $id = post_int('id');
    if ($a === 'save') {
        $username = strtolower(post_str('username', 50)); $name = post_str('full_name', 150); $email = post_str('email', 190);
        $role = post_str('role', 20); $region = post_int('region_id') ?: null; $school = post_int('school_id') ?: null; $pw = (string)($_POST['password'] ?? '');
        $err = null;
        if (!preg_match('/^[a-z0-9._-]{3,50}$/', $username)) { $err = 'Username: 3-50 characters (letters, numbers . _ -).'; }
        elseif ($name === '') { $err = 'Full name is required.'; }
        elseif ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) { $err = 'Invalid email address.'; }
        elseif (!in_array($role, $roles, true)) { $err = 'Select a role.'; }
        elseif ($role === 'regional_officer' && !$region) { $err = 'A regional officer must be assigned a region.'; }
        elseif ($role === 'school_officer' && !$school) { $err = 'A school officer must be assigned a school.'; }
        elseif (!$id && ($pe = password_policy_error($pw)) !== null) { $err = $pe; }
        if (!in_array($role, ['regional_officer'], true)) { $region = null; }
        if ($role !== 'school_officer') { $school = null; }
        if ($id && $id === (int)$me['id'] && $role !== 'super_admin') { $err = 'You cannot remove your own Super Administrator role.'; }
        if ($err) { flash('err', $err); redirect('admin/users.php' . ($id ? '?edit=' . $id : '')); }
        try {
            if ($id) {
                db_exec('UPDATE users SET username=?, full_name=?, email=?, role=?, region_id=?, school_id=? WHERE id=?', [$username, $name, $email ?: null, $role, $region, $school, $id]);
                audit('user_updated', 'user', $id, "$username / $role"); flash('ok', 'User updated.');
            } else {
                db_exec('INSERT INTO users (username, full_name, email, password_hash, role, region_id, school_id, must_change_pw) VALUES (?,?,?,?,?,?,?,1)',
                    [$username, $name, $email ?: null, password_hash($pw, PASSWORD_DEFAULT), $role, $region, $school]);
                audit('user_created', 'user', db_insert_id(), "$username / $role"); flash('ok', "User '$username' created. They must change the password at first sign-in.");
            }
        } catch (PDOException $ex) { flash('err', $ex->getCode() === '23000' ? 'That username is already taken.' : 'Could not save user.'); }
        redirect('admin/users.php');
    }
    $target = $id ? db_one('SELECT * FROM users WHERE id = ?', [$id]) : null;
    if (!$target) { redirect('admin/users.php'); }
    if ($a === 'toggle') {
        if ($id === (int)$me['id']) { flash('err', 'You cannot deactivate your own account.'); }
        else { db_exec('UPDATE users SET is_active = 1 - is_active WHERE id = ?', [$id]); audit('user_toggled', 'user', $id, $target['username']); flash('ok', 'Account status changed.'); }
    } elseif ($a === 'reset') {
        $pw = gen_password();
        db_exec('UPDATE users SET password_hash = ?, must_change_pw = 1, failed_attempts = 0, locked_until = NULL WHERE id = ?', [password_hash($pw, PASSWORD_DEFAULT), $id]);
        audit('password_reset', 'user', $id, $target['username']);
        flash('warn', "Temporary password for '{$target['username']}': $pw  (shown once; the user must change it at next sign-in)");
    } elseif ($a === 'unlock') {
        db_exec('UPDATE users SET failed_attempts = 0, locked_until = NULL WHERE id = ?', [$id]); audit('user_unlocked', 'user', $id, $target['username']); flash('ok', 'Account unlocked.');
    }
    redirect('admin/users.php');
}

$users = db_all('SELECT u.*, r.name AS region_name, s.name AS school_name FROM users u LEFT JOIN regions r ON r.id = u.region_id LEFT JOIN schools s ON s.id = u.school_id ORDER BY u.is_active DESC, u.role, u.username');
$edit = $editId ? db_one('SELECT * FROM users WHERE id = ?', [$editId]) : null;
$regions = db_all('SELECT id, name FROM regions ORDER BY name');
$schools = db_all('SELECT id, name, code FROM schools WHERE is_active = 1 ORDER BY name');
$f = $edit ?: ['id' => 0, 'username' => '', 'full_name' => '', 'email' => '', 'role' => '', 'region_id' => '', 'school_id' => ''];
admin_header('Users & roles');
?>
<div class="row g-3">
  <div class="col-xl-8">
    <div class="panel"><div class="table-responsive"><table class="table align-middle mb-0">
      <thead><tr><th>User</th><th>Role</th><th>Scope</th><th>Last sign-in</th><th>Status</th><th></th></tr></thead><tbody>
      <?php foreach ($users as $x): $locked = $x['locked_until'] && strtotime($x['locked_until']) > time(); ?>
        <tr><td><strong><?= e($x['username']) ?></strong><br><small class="text-muted"><?= e($x['full_name']) ?></small></td><td><?= e(role_label($x['role'])) ?></td>
          <td class="small"><?= e($x['region_name'] ?: ($x['school_name'] ?: 'National')) ?></td><td class="small"><?= e(fmt_dt($x['last_login_at'])) ?></td>
          <td><?= $x['is_active'] ? '<span class="badge text-bg-success">Active</span>' : '<span class="badge text-bg-secondary">Disabled</span>' ?><?= $locked ? ' <span class="badge text-bg-danger">Locked</span>' : '' ?></td>
          <td class="text-nowrap">
            <a class="btn btn-sm btn-outline-primary" href="?edit=<?= $x['id'] ?>">Edit</a>
            <form method="post" class="d-inline"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $x['id'] ?>">
              <button class="btn btn-sm btn-outline-warning" name="action" value="reset" data-confirm="Generate a new temporary password for this user?">Reset pw</button>
              <?php if ($locked): ?><button class="btn btn-sm btn-outline-secondary" name="action" value="unlock">Unlock</button><?php endif; ?>
              <?php if ((int)$x['id'] !== (int)$me['id']): ?><button class="btn btn-sm btn-outline-secondary" name="action" value="toggle"><?= $x['is_active'] ? 'Disable' : 'Enable' ?></button><?php endif; ?></form></td></tr>
      <?php endforeach; ?></tbody></table></div></div>
  </div>
  <div class="col-xl-4">
    <div class="panel"><div class="panel-h"><?= $edit ? 'Edit user' : 'Add user' ?><?php if ($edit): ?><a class="btn btn-sm btn-link" href="users.php">New</a><?php endif; ?></div><div class="panel-b">
      <form method="post" autocomplete="off"><?= csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?= (int)$f['id'] ?>">
        <div class="mb-2"><label class="form-label small mb-1">Username</label><input class="form-control form-control-sm" name="username" value="<?= e($f['username']) ?>" required maxlength="50"></div>
        <div class="mb-2"><label class="form-label small mb-1">Full name</label><input class="form-control form-control-sm" name="full_name" value="<?= e($f['full_name']) ?>" required></div>
        <div class="mb-2"><label class="form-label small mb-1">Email (optional)</label><input class="form-control form-control-sm" name="email" value="<?= e($f['email']) ?>"></div>
        <div class="mb-2"><label class="form-label small mb-1">Role</label><select class="form-select form-select-sm" name="role" required><option value="">Select</option>
          <?php foreach ($roles as $r): ?><option value="<?= $r ?>" <?= $f['role'] === $r ? 'selected' : '' ?>><?= e(role_label($r)) ?></option><?php endforeach; ?></select></div>
        <div class="mb-2"><label class="form-label small mb-1">Region <span class="text-muted">(regional officer)</span></label><select class="form-select form-select-sm" name="region_id"><option value="">-</option>
          <?php foreach ($regions as $r): ?><option value="<?= $r['id'] ?>" <?= (int)$f['region_id'] === (int)$r['id'] ? 'selected' : '' ?>><?= e($r['name']) ?></option><?php endforeach; ?></select></div>
        <div class="mb-2"><label class="form-label small mb-1">School <span class="text-muted">(school officer)</span></label><select class="form-select form-select-sm" name="school_id"><option value="">-</option>
          <?php foreach ($schools as $s): ?><option value="<?= $s['id'] ?>" <?= (int)$f['school_id'] === (int)$s['id'] ? 'selected' : '' ?>><?= e($s['name']) ?> (<?= e($s['code']) ?>)</option><?php endforeach; ?></select></div>
        <?php if (!$edit): ?><div class="mb-3"><label class="form-label small mb-1">Initial password</label><input type="password" class="form-control form-control-sm" name="password" required autocomplete="new-password">
          <div class="form-text">Min <?= (int)cfg('security.min_password_length') ?> chars, letters + numbers. User must change it at first sign-in.</div></div><?php endif; ?>
        <button class="btn btn-navy btn-sm w-100">Save user</button>
      </form></div></div>
  </div>
</div>
<?php admin_footer();
