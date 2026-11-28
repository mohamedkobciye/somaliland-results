<?php
// Temporary - shows the real PHP error. DELETE after use.
ini_set('display_errors', '1');
error_reporting(E_ALL);
while (ob_get_level()) { ob_end_flush(); }
header('Content-Type: text/plain; charset=utf-8');
register_shutdown_function(function () {
    $e = error_get_last();
    if ($e) { echo "\n\nFATAL: {$e['message']}\nFile: {$e['file']} line {$e['line']}\n"; }
});
echo "Step 1: PHP " . PHP_VERSION . " running\n"; flush();
echo "disable_functions: " . ini_get('disable_functions') . "\n";
echo "open_basedir: " . ini_get('open_basedir') . "\n"; flush();
echo "Step 2: loading config...\n"; flush();
$cfg = require __DIR__ . '/config/config.php';
echo "  OK (db user: {$cfg['db']['user']}, db name: {$cfg['db']['name']})\n"; flush();
echo "Step 3: connecting to database...\n"; flush();
try {
    $c = $cfg['db'];
    new PDO("mysql:host={$c['host']};port={$c['port']};dbname={$c['name']};charset=utf8mb4", $c['user'], $c['pass']);
    echo "  OK\n";
} catch (Throwable $t) { echo "  FAILED: " . $t->getMessage() . "\n"; }
flush();
echo "Step 4: loading the application...\n"; flush();
$_SERVER['SCRIPT_NAME'] = '/index.php';
require __DIR__ . '/includes/bootstrap.php';
echo "  OK - application loads fine\n";
