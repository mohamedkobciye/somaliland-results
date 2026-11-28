<?php
declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';
$u = require_perm('audit');
$tab = ($_GET['tab'] ?? 'marks') === 'system' ? 'system' : 'marks';
$q = trim((string)($_GET['q'] ?? '')); $from = (string)($_GET['from'] ?? ''); $to = (string)($_GET['to'] ?? '');
$okDate = fn($d) => (bool)preg_match('/^\d{4}-\d{2}-\d{2}$/', $d);

if ($tab === 'marks') {
    $w = ' WHERE 1=1'; $p = [];
    if ($q !== '') { $like = '%' . addcslashes($q, '%_\\') . '%'; $w .= ' AND (r.roll_number LIKE ? OR ma.username LIKE ?)'; array_push($p, $like, $like); }
    if ($okDate($from)) { $w .= ' AND ma.created_at >= ?'; $p[] = $from . ' 00:00:00'; }
    if ($okDate($to)) { $w .= ' AND ma.created_at <= ?'; $p[] = $to . ' 23:59:59'; }
    $base = ' FROM mark_audit ma JOIN registrations r ON r.id = ma.registration_id JOIN exam_subjects es ON es.id = ma.exam_subject_id JOIN subjects sub ON sub.id = es.subject_id' . $w;
    $pg = paginate((int)db_val('SELECT COUNT(*)' . $base, $p), 50, get_int('page', 1));
    $rows = db_all('SELECT ma.*, r.roll_number, sub.code AS subj' . $base . ' ORDER BY ma.id DESC LIMIT ' . $pg['per'] . ' OFFSET ' . $pg['offset'], $p);
} else {
    $w = ' WHERE 1=1'; $p = [];
    if ($q !== '') { $like = '%' . addcslashes($q, '%_\\') . '%'; $w .= ' AND (username LIKE ? OR action LIKE ? OR details LIKE ?)'; array_push($p, $like, $like, $like); }
    if ($okDate($from)) { $w .= ' AND created_at >= ?'; $p[] = $from . ' 00:00:00'; }
    if ($okDate($to)) { $w .= ' AND created_at <= ?'; $p[] = $to . ' 23:59:59'; }
    $pg = paginate((int)db_val('SELECT COUNT(*) FROM audit_logs' . $w, $p), 50, get_int('page', 1));
    $rows = db_all('SELECT * FROM audit_logs' . $w . ' ORDER BY id DESC LIMIT ' . $pg['per'] . ' OFFSET ' . $pg['offset'], $p);
}
admin_header('Audit trail');
?>
<ul class="nav nav-tabs mb-3"><li class="nav-item"><a class="nav-link <?= $tab === 'marks' ? 'active' : '' ?>" href="?tab=marks">Mark change history</a></li>
  <li class="nav-item"><a class="nav-link <?= $tab === 'system' ? 'active' : '' ?>" href="?tab=system">System activity</a></li></ul>
<form class="row g-2 mb-3"><input type="hidden" name="tab" value="<?= e($tab) ?>">
  <div class="col-md-4"><input class="form-control form-control-sm" name="q" value="<?= e($q) ?>" placeholder="<?= $tab === 'marks' ? 'Roll number or user' : 'User, action or details' ?>"></div>
  <div class="col-auto"><input type="date" class="form-control form-control-sm" name="from" value="<?= e($from) ?>"></div><div class="col-auto"><input type="date" class="form-control form-control-sm" name="to" value="<?= e($to) ?>"></div>
  <div class="col-auto"><button class="btn btn-navy btn-sm">Filter</button></div></form>
<div class="panel"><div class="table-responsive"><table class="table table-sm table-hover align-middle mb-0">
<?php if ($tab === 'marks'): ?>
  <thead><tr><th>When</th><th>Roll no.</th><th>Subject</th><th>Old</th><th>New</th><th>Source</th><th>By</th><th>IP</th><th>Reason</th></tr></thead><tbody>
  <?php foreach ($rows as $r): ?><tr><td class="text-nowrap small"><?= e(fmt_dt($r['created_at'])) ?></td><td><?= e($r['roll_number']) ?></td><td><?= e($r['subj']) ?></td>
    <td><?= $r['old_status'] ? e(mark_display($r['old_status'], $r['old_marks']) ?: 'pending') : '<span class="text-muted">new</span>' ?></td>
    <td class="fw-semibold"><?= e(mark_display($r['new_status'], $r['new_marks']) ?: 'pending') ?></td><td><?= e($r['source']) ?></td>
    <td><?= e($r['username'] ?? '') ?></td><td class="small"><?= e($r['ip_address']) ?></td><td class="small"><?= e($r['reason']) ?></td></tr><?php endforeach; ?>
<?php else: ?>
  <thead><tr><th>When</th><th>User</th><th>Action</th><th>Entity</th><th>Details</th><th>IP</th></tr></thead><tbody>
  <?php foreach ($rows as $r): ?><tr><td class="text-nowrap small"><?= e(fmt_dt($r['created_at'])) ?></td><td><?= e($r['username'] ?? '-') ?></td><td><span class="badge text-bg-light border"><?= e($r['action']) ?></span></td>
    <td class="small"><?= e(trim(($r['entity'] ?? '') . ' ' . ($r['entity_id'] ?? ''))) ?></td><td class="small"><?= e(mb_strimwidth((string)$r['details'], 0, 160, '...')) ?></td><td class="small"><?= e($r['ip_address']) ?></td></tr><?php endforeach; ?>
<?php endif; if (!$rows): ?><tr><td colspan="9" class="text-center text-muted py-4">No entries.</td></tr><?php endif; ?></tbody></table></div>
  <div class="panel-b pb-0 pager"><?= pager_html($pg) ?></div></div>
<?php admin_footer();
