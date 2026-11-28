<?php
// Command-line installer:  php database/install_cli.php <admin_user> <admin_password> [--demo]
if (PHP_SAPI !== 'cli') { exit('CLI only'); }
define('APP_ROOT', dirname(__DIR__));
$GLOBALS['CONFIG'] = require APP_ROOT . '/config/config.php';
require APP_ROOT . '/includes/installer.php';
[$s, $user, $pass] = array_pad($argv, 3, null);
if (!$user || !$pass) { exit("Usage: php database/install_cli.php <admin_user> <admin_password> [--demo]\n"); }
$c = $GLOBALS['CONFIG']['db'];
$pdo = installer_pdo($c, true);
echo 'Schema statements executed: ' . installer_run_schema($pdo) . "\n";
if (!$pdo->query("SELECT 1 FROM users WHERE username = " . $pdo->quote($user))->fetch()) {
    installer_create_user($pdo, $user, 'System Administrator', $pass, 'super_admin');
    echo "Super administrator '$user' created.\n";
}
if (in_array('--demo', $argv, true)) {
    print_r(installer_seed_demo($pdo, 'Demo@Pass2025!'));
    require_once APP_ROOT . '/includes/bootstrap.php';
    foreach (db_all('SELECT id FROM exams') as $e) { recompute_results((int)$e['id']); }
    echo "Demo users: ministry, regional, school (password Demo@Pass2025!)\n";
}
file_put_contents(APP_ROOT . '/storage/installed.lock', date('c'));
echo "Done.\n";
