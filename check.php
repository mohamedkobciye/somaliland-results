<?php
// Temporary server check - DELETE after use.
header('Content-Type: text/plain; charset=utf-8');
echo 'PHP version: ' . PHP_VERSION . (version_compare(PHP_VERSION, '8.1.0', '>=') ? "  OK\n" : "  TOO OLD - choose PHP 8.1 or newer in cPanel\n");
foreach (['pdo_mysql', 'zip', 'mbstring'] as $ext) {
    echo "Extension $ext: " . (extension_loaded($ext) ? 'OK' : 'MISSING - enable it in cPanel > Select PHP Version') . "\n";
}
foreach (['storage/backups', 'storage/tmp'] as $d) {
    echo "Folder $d writable: " . (is_writable(__DIR__ . '/' . $d) ? 'OK' : 'NO - set permission 755') . "\n";
}
echo 'config.local.php present: ' . (is_file(__DIR__ . '/config/config.local.php') ? 'OK' : 'MISSING') . "\n";
try {
    $c = (require __DIR__ . '/config/config.php')['db'];
    $pdo = new PDO("mysql:host={$c['host']};port={$c['port']};dbname={$c['name']};charset=utf8mb4", $c['user'], $c['pass'],
                   [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    echo "Database connection: OK\n";
    echo 'Super admin exists: ' . ($pdo->query("SELECT COUNT(*) FROM users WHERE role='super_admin'")->fetchColumn() ? 'OK' : 'NO - run the SQL') . "\n";
} catch (Throwable $e) {
    echo 'Database connection: FAILED - ' . $e->getMessage() . "\n";
}
