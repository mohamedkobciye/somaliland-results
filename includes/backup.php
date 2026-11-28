<?php
declare(strict_types=1);
/**
 * Pure-PHP database backup (no mysqldump needed, works on XAMPP/Windows and Linux).
 * Writes gzip-compressed SQL into storage/backups/ (web access denied by .htaccess).
 */
function backup_dir(): string
{
    $d = APP_ROOT . '/storage/backups';
    if (!is_dir($d)) { mkdir($d, 0750, true); }
    return $d;
}

function backup_run(string $trigger = 'manual'): string
{
    @set_time_limit(0);
    $pdo = db();
    $name = 'backup_' . date('Ymd_His') . '_' . bin2hex(random_bytes(3)) . '.sql.gz';
    $path = backup_dir() . '/' . $name;
    $gz = gzopen($path, 'wb9');
    if (!$gz) { throw new RuntimeException('Cannot write backup file.'); }
    gzwrite($gz, "-- Somaliland Results Portal backup\n-- Created: " . date('c') . " ($trigger)\nSET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\n\n");
    $tables = $pdo->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'")->fetchAll(PDO::FETCH_NUM);
    foreach ($tables as [$t]) {
        $create = $pdo->query('SHOW CREATE TABLE `' . str_replace('`', '', $t) . '`')->fetch(PDO::FETCH_NUM)[1];
        gzwrite($gz, "DROP TABLE IF EXISTS `$t`;\n$create;\n\n");
        $stmt = $pdo->query('SELECT * FROM `' . str_replace('`', '', $t) . '`', PDO::FETCH_NUM);
        $batch = []; $cols = null;
        while ($row = $stmt->fetch(PDO::FETCH_NUM)) {
            $vals = array_map(fn($v) => $v === null ? 'NULL' : $pdo->quote((string)$v), $row);
            $batch[] = '(' . implode(',', $vals) . ')';
            if (count($batch) >= 500) { gzwrite($gz, "INSERT INTO `$t` VALUES " . implode(",\n", $batch) . ";\n"); $batch = []; }
        }
        if ($batch) { gzwrite($gz, "INSERT INTO `$t` VALUES " . implode(",\n", $batch) . ";\n"); }
        gzwrite($gz, "\n");
    }
    gzwrite($gz, "SET FOREIGN_KEY_CHECKS=1;\n");
    gzclose($gz);
    set_setting('last_backup_at', (string)time());
    backup_rotate();
    return $name;
}

function backup_rotate(): void
{
    $files = backup_list();
    $keep = (int)cfg('backup.keep');
    foreach (array_slice($files, $keep) as $f) { @unlink(backup_dir() . '/' . $f['name']); }
}

function backup_list(): array
{
    $out = [];
    foreach (glob(backup_dir() . '/backup_*.sql.gz') ?: [] as $f) {
        $out[] = ['name' => basename($f), 'size' => filesize($f), 'time' => filemtime($f)];
    }
    usort($out, fn($a, $b) => $b['time'] <=> $a['time']);
    return $out;
}

/** Called after an admin signs in: takes a backup if the last one is older than the configured interval. */
function backup_maybe_auto(): void
{
    try {
        $last = (int)setting('last_backup_at', '0');
        if (time() - $last >= (int)cfg('backup.auto_every_hours') * 3600) {
            $n = backup_run('auto');
            audit('backup_auto', 'backup', $n, 'Automatic backup created');
        }
    } catch (Throwable $ex) { error_log('auto backup failed: ' . $ex->getMessage()); }
}
