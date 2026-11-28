<?php
declare(strict_types=1);
/**
 * One-time web installer. Creates the database, tables, reference data and the first
 * Super Administrator. It locks itself (storage/installed.lock) when finished.
 * DELETE this file from production servers after installation.
 */
define('APP_ROOT', __DIR__);
$GLOBALS['CONFIG'] = require APP_ROOT . '/config/config.php';
require APP_ROOT . '/includes/installer.php';
session_name('SLRINSTALL'); session_start();
header('Content-Type: text/html; charset=utf-8'); header('X-Frame-Options: DENY'); header('Cache-Control: no-store');

$e = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$locked = is_file(APP_ROOT . '/storage/installed.lock');
$msg = null; $done = null; $c = $GLOBALS['CONFIG']['db'];
$base = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'])), '/');

if (!$locked && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    if (!hash_equals($_SESSION['t'] ?? '', (string)($_POST['t'] ?? ''))) { $msg = 'Session expired; reload the page.'; }
    else {
        $c = ['host' => trim($_POST['host'] ?? 'localhost'), 'port' => (int)($_POST['port'] ?? 3306), 'name' => trim($_POST['name'] ?? ''),
              'user' => trim($_POST['user'] ?? ''), 'pass' => (string)($_POST['pass'] ?? '')];
        $au = strtolower(trim($_POST['admin_user'] ?? '')); $an = trim($_POST['admin_name'] ?? ''); $ap = (string)($_POST['admin_pass'] ?? '');
        try {
            if (!preg_match('/^[A-Za-z0-9_]{1,64}$/', $c['name'])) { throw new RuntimeException('Database name may contain only letters, numbers and underscore.'); }
            if (!preg_match('/^[a-z0-9._-]{3,50}$/', $au) || $an === '') { throw new RuntimeException('Enter an administrator username (3+ characters) and full name.'); }
            if (strlen($ap) < 10 || !preg_match('/[A-Za-z]/', $ap) || !preg_match('/\d/', $ap)) { throw new RuntimeException('Administrator password: at least 10 characters with letters and numbers.'); }
            if ($ap !== ($_POST['admin_pass2'] ?? '')) { throw new RuntimeException('Passwords do not match.'); }
            $pdo = installer_pdo($c, true);
            installer_run_schema($pdo);
            if (!$pdo->query('SELECT 1 FROM users WHERE username = ' . $pdo->quote($au))->fetch()) { installer_create_user($pdo, $au, $an, $ap, 'super_admin'); }
            installer_write_local_config($c);
            $demo = false;
            if (!empty($_POST['demo'])) {
                installer_seed_demo($pdo, bin2hex(random_bytes(6)) . 'Aa1');   // random password; reset from Users page
                $GLOBALS['CONFIG']['db'] = $c;
                require_once APP_ROOT . '/includes/bootstrap.php';
                foreach (db_all('SELECT id FROM exams') as $x) { recompute_results((int)$x['id']); }
                $demo = true;
            }
            file_put_contents(APP_ROOT . '/storage/installed.lock', date('c'));
            $done = ['demo' => $demo, 'user' => $au];
        } catch (Throwable $ex) { $msg = 'Installation failed: ' . $ex->getMessage(); }
    }
}
$_SESSION['t'] = $_SESSION['t'] ?? bin2hex(random_bytes(16));
?><!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex">
<title>Install - National Examination Results Portal</title>
<link rel="stylesheet" href="<?= $e($base) ?>/assets/vendor/bootstrap/css/bootstrap.min.css"><link rel="stylesheet" href="<?= $e($base) ?>/assets/css/app.css"></head>
<body><div class="container py-5" style="max-width:720px">
<div class="text-center mb-4"><img src="<?= $e($base) ?>/assets/img/logo.svg" width="72" alt=""><h1 class="h4 mt-2 text-navy">National Examination Results Portal &mdash; Installation</h1></div>
<?php if ($locked && !$done): ?>
  <div class="alert alert-warning">The system is already installed. For security, delete <code>install.php</code> from the server. To reinstall, delete <code>storage/installed.lock</code> (this will not erase the database).</div>
  <a class="btn btn-navy" href="<?= $e($base) ?>/admin/login.php">Go to administrator sign in</a>
<?php elseif ($done): ?>
  <div class="alert alert-success"><strong>Installation complete.</strong> Super administrator <code><?= $e($done['user']) ?></code> has been created.<?= $done['demo'] ? ' Demo data (180 students, published 2025 exam) was loaded; demo officer accounts <code>ministry</code>, <code>regional</code>, <code>school</code> have random passwords - reset them from Users &amp; Roles if you want to use them.' : '' ?></div>
  <div class="alert alert-danger"><strong>Now delete <code>install.php</code></strong> from the server.</div>
  <a class="btn btn-navy" href="<?= $e($base) ?>/admin/login.php">Sign in</a> <a class="btn btn-outline-secondary" href="<?= $e($base) ?>/index.php">Public portal</a>
<?php else: ?>
  <?php if ($msg): ?><div class="alert alert-danger"><?= $e($msg) ?></div><?php endif; ?>
  <?php foreach (['pdo_mysql' => 'PDO MySQL', 'zip' => 'ZIP (Excel files)', 'mbstring' => 'mbstring'] as $ext => $label): if (!extension_loaded($ext)): ?>
    <div class="alert alert-danger">PHP extension missing: <strong><?= $e($label) ?></strong> (enable it in php.ini).</div><?php endif; endforeach;
  foreach (['storage/backups', 'storage/tmp', 'config'] as $dir): if (!is_writable(APP_ROOT . '/' . $dir)): ?><div class="alert alert-danger">Folder not writable: <code><?= $e($dir) ?></code></div><?php endif; endforeach; ?>
  <form method="post" class="card card-body shadow-sm" autocomplete="off"><input type="hidden" name="t" value="<?= $e($_SESSION['t']) ?>">
    <h2 class="h6 text-navy">1. Database connection</h2>
    <div class="row g-2 mb-3">
      <div class="col-md-5"><label class="form-label small">Host</label><input class="form-control" name="host" value="<?= $e($c['host']) ?>" required></div>
      <div class="col-md-3"><label class="form-label small">Port</label><input class="form-control" name="port" value="<?= $e($c['port']) ?>" required></div>
      <div class="col-md-4"><label class="form-label small">Database name</label><input class="form-control" name="name" value="<?= $e($c['name']) ?>" required></div>
      <div class="col-md-6"><label class="form-label small">DB user</label><input class="form-control" name="user" value="<?= $e($c['user']) ?>" required></div>
      <div class="col-md-6"><label class="form-label small">DB password</label><input class="form-control" type="password" name="pass" value=""></div>
    </div>
    <h2 class="h6 text-navy">2. Super administrator</h2>
    <div class="row g-2 mb-3">
      <div class="col-md-6"><label class="form-label small">Username</label><input class="form-control" name="admin_user" required></div>
      <div class="col-md-6"><label class="form-label small">Full name</label><input class="form-control" name="admin_name" required></div>
      <div class="col-md-6"><label class="form-label small">Password (10+ chars, letters &amp; numbers)</label><input class="form-control" type="password" name="admin_pass" required></div>
      <div class="col-md-6"><label class="form-label small">Confirm password</label><input class="form-control" type="password" name="admin_pass2" required></div>
    </div>
    <div class="form-check mb-3"><input class="form-check-input" type="checkbox" name="demo" id="demo" value="1"><label class="form-check-label" for="demo">Load demo data (sample schools, 180 students, a published 2025 exam) &mdash; <strong>never on a production server</strong></label></div>
    <button class="btn btn-navy btn-lg">Install</button>
  </form>
<?php endif; ?></div></body></html>
