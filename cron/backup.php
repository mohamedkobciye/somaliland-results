<?php
// Nightly backup:  php cron/backup.php
if (PHP_SAPI !== 'cli') { http_response_code(403); exit('CLI only'); }
require __DIR__ . '/../includes/bootstrap.php';
$name = backup_run('cron');
audit('backup_cron', 'backup', $name, 'Scheduled backup');
echo "Backup written: $name\n";
