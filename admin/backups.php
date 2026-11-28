<?php
declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';
$u = require_perm('backups');

if (isset($_GET['download'])) {
    $name = basename((string)$_GET['download']);
    $path = backup_dir() . '/' . $name;
    if (!preg_match('/^backup_[0-9]{8}_[0-9]{6}_[a-f0-9]{6}\.sql\.gz$/', $name) || !is_file($path)) { not_found(); }
    audit('backup_downloaded', 'backup', $name);
    header('Content-Type: application/gzip'); header('Content-Disposition: attachment; filename="' . $name . '"'); header('Content-Length: ' . filesize($path));
    readfile($path); exit;
}
if (is_post()) {
    csrf_verify();
    try { $n = backup_run('manual by ' . $u['username']); audit('backup_created', 'backup', $n); flash('ok', "Backup created: $n"); }
    catch (Throwable $ex) { error_log($ex->getMessage()); flash('err', 'Backup failed. Check that storage/backups is writable.'); }
    redirect('admin/backups.php');
}
$list = backup_list(); $last = (int)setting('last_backup_at', '0');
admin_header('Database backups');
?>
<div class="row g-3"><div class="col-lg-8">
  <div class="panel"><div class="panel-h">Stored backups <form method="post"><?= csrf_field() ?><button class="btn btn-green btn-sm"><i class="bi bi-database-add"></i> Create backup now</button></form></div>
    <div class="table-responsive"><table class="table align-middle mb-0"><thead><tr><th>File</th><th>Created</th><th class="text-end">Size</th><th></th></tr></thead><tbody>
    <?php foreach ($list as $b): ?><tr><td class="small"><?= e($b['name']) ?></td><td><?= e(date('d M Y H:i', $b['time'])) ?></td><td class="text-end"><?= e(number_format($b['size'] / 1024, 1)) ?> KB</td>
      <td class="text-end"><a class="btn btn-sm btn-outline-primary" href="?download=<?= e(urlencode($b['name'])) ?>"><i class="bi bi-download"></i> Download</a></td></tr><?php endforeach;
    if (!$list): ?><tr><td colspan="4" class="text-center text-muted py-4">No backups yet.</td></tr><?php endif; ?></tbody></table></div></div>
</div><div class="col-lg-4"><div class="panel"><div class="panel-h">Automatic backups</div><div class="panel-b small">
  <p>Last backup: <strong><?= $last ? e(date('d M Y H:i', $last)) : 'never' ?></strong>.</p>
  <p>A backup is taken automatically when an administrator signs in and the last one is older than <?= (int)cfg('backup.auto_every_hours') ?> hours. The newest <?= (int)cfg('backup.keep') ?> are kept.</p>
  <p class="mb-1"><strong>Recommended:</strong> also schedule the command-line backup so it runs nightly even if nobody signs in:</p>
  <code class="d-block mb-2">php <?= e(APP_ROOT) ?>/cron/backup.php</code>
  <ul class="mb-0"><li>Linux: add to <code>crontab -e</code>: <code>0 2 * * * php .../cron/backup.php</code></li><li>Windows (XAMPP): Task Scheduler, daily, running <code>php.exe</code> with that script.</li><li>Copy backups off the server regularly.</li></ul>
</div></div></div></div>
<?php admin_footer();
