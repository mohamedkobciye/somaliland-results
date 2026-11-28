<?php
declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';
$u = require_perm('dashboard');
[$w, $p] = scope_sql();

$base = ' FROM students s JOIN schools sc ON sc.id = s.school_id JOIN districts d ON d.id = sc.district_id WHERE 1=1' . $w;
$stat = [
    'students' => (int)db_val('SELECT COUNT(*)' . $base, $p),
    'schools'  => (int)db_val('SELECT COUNT(*) FROM schools sc JOIN districts d ON d.id = sc.district_id WHERE sc.is_active = 1' . $w, $p),
    'regions'  => (int)db_val('SELECT COUNT(DISTINCT d.region_id) FROM schools sc JOIN districts d ON d.id = sc.district_id WHERE 1=1' . $w, $p),
];
$regBase = ' FROM registrations r JOIN exams e ON e.id = r.exam_id JOIN students s ON s.id = r.student_id JOIN schools sc ON sc.id = s.school_id JOIN districts d ON d.id = sc.district_id WHERE 1=1' . $w;
$stat['records']     = (int)db_val('SELECT COUNT(*)' . $regBase, $p);
$stat['published']   = (int)db_val('SELECT COUNT(*)' . $regBase . ' AND e.is_published = 1', $p);
$stat['unpublished'] = (int)db_val('SELECT COUNT(*)' . $regBase . ' AND e.is_published = 0', $p);
if (in_array($u['role'], ['super_admin', 'ministry_admin'], true)) { $stat['regions'] = (int)db_val('SELECT COUNT(*) FROM regions'); }

$examRows = db_all(
    "SELECT e.id, e.session_name, e.is_published, y.year, COUNT(r.id) AS cands,
            SUM(rs.status = 'PASS') AS pass, SUM(rs.status = 'FAIL') AS fail, SUM(r.id IS NOT NULL AND (rs.status = 'INCOMPLETE' OR rs.status IS NULL)) AS inc,
            AVG(CASE WHEN rs.status <> 'INCOMPLETE' THEN rs.percentage END) AS avgp
       FROM exams e JOIN exam_years y ON y.id = e.exam_year_id
       LEFT JOIN registrations r ON r.exam_id = e.id
       LEFT JOIN students s ON s.id = r.student_id
       LEFT JOIN schools sc ON sc.id = s.school_id LEFT JOIN districts d ON d.id = sc.district_id
       LEFT JOIN result_summaries rs ON rs.registration_id = r.id
      WHERE (r.id IS NULL OR 1=1" . $w . ")
      GROUP BY e.id ORDER BY y.year DESC, e.id DESC", $p);

$recent = can('audit') ? db_all('SELECT * FROM audit_logs ORDER BY id DESC LIMIT 8') : [];
admin_header('Dashboard');
$cards = [
    ['people', 'Registered students', $stat['students'], ''], ['building', 'Schools', $stat['schools'], 'g'],
    ['journal-text', 'Examination records', $stat['records'], ''], ['geo-alt', 'Regions', $stat['regions'], 'g'],
    ['check2-circle', 'Published results', $stat['published'], 'g'], ['hourglass-split', 'Unpublished results', $stat['unpublished'], 'o'],
];
?>
<div class="row g-3 mb-4">
<?php foreach ($cards as [$ico, $lbl, $num, $cls]): ?>
  <div class="col-6 col-xl-4"><div class="stat-card"><div class="ico <?= $cls ?>"><i class="bi bi-<?= $ico ?>"></i></div>
    <div><div class="num"><?= number_format($num) ?></div><div class="lbl"><?= e($lbl) ?></div></div></div></div>
<?php endforeach; ?>
</div>

<div class="row g-3">
  <div class="col-xl-8">
    <div class="panel"><div class="panel-h">Examinations overview<?php if (can('exams')): ?><a class="btn btn-sm btn-outline-primary" href="<?= e(url('admin/exams.php')) ?>">Manage</a><?php endif; ?></div>
      <div class="table-responsive"><table class="table table-hover align-middle mb-0">
        <thead><tr><th>Exam</th><th>Status</th><th class="text-end">Candidates</th><th class="text-end">Pass</th><th class="text-end">Fail</th><th class="text-end">Incomplete</th><th style="width:150px">Pass rate</th></tr></thead>
        <tbody>
        <?php foreach ($examRows as $x): $done = (int)$x['pass'] + (int)$x['fail']; $rate = $done ? 100 * $x['pass'] / $done : 0; ?>
          <tr><td><strong><?= e($x['year']) ?></strong> <span class="text-muted"><?= e($x['session_name']) ?></span></td>
            <td><?= $x['is_published'] ? '<span class="badge text-bg-success">Published</span>' : '<span class="badge text-bg-warning">Unpublished</span>' ?></td>
            <td class="text-end"><?= number_format((int)$x['cands']) ?></td><td class="text-end"><?= number_format((int)$x['pass']) ?></td>
            <td class="text-end"><?= number_format((int)$x['fail']) ?></td><td class="text-end"><?= number_format((int)$x['inc']) ?></td>
            <td><div class="bar"><i style="width:<?= round($rate) ?>%"></i></div><small class="text-muted"><?= $done ? fmt_num($rate, 1) . '%' : '-' ?></small></td></tr>
        <?php endforeach; if (!$examRows): ?><tr><td colspan="7" class="text-center text-muted py-4">No examinations yet.</td></tr><?php endif; ?>
        </tbody></table></div>
    </div>
  </div>
  <div class="col-xl-4">
    <div class="panel mb-3"><div class="panel-h">Quick actions</div><div class="panel-b d-grid gap-2">
      <a class="btn btn-outline-primary text-start" href="<?= e(url('admin/students.php')) ?>"><i class="bi bi-person-plus"></i> Register / find students</a>
      <a class="btn btn-outline-primary text-start" href="<?= e(url('admin/marks.php')) ?>"><i class="bi bi-pencil-square"></i> Enter marks</a>
      <a class="btn btn-outline-primary text-start" href="<?= e(url('admin/reports.php')) ?>"><i class="bi bi-bar-chart-line"></i> View reports</a>
      <?php if (can('publish')): ?><a class="btn btn-navy text-start" href="<?= e(url('admin/publish.php')) ?>"><i class="bi bi-megaphone"></i> Publish results</a><?php endif; ?>
    </div></div>
    <?php if ($recent): ?>
    <div class="panel"><div class="panel-h">Recent activity<a class="btn btn-sm btn-link" href="<?= e(url('admin/audit.php')) ?>">All</a></div>
      <ul class="list-group list-group-flush small">
        <?php foreach ($recent as $a): ?><li class="list-group-item"><strong><?= e($a['action']) ?></strong> <span class="text-muted">by <?= e($a['username'] ?? 'system') ?></span><br><span class="text-muted"><?= e(fmt_dt($a['created_at'])) ?></span></li><?php endforeach; ?>
      </ul></div>
    <?php endif; ?>
  </div>
</div>
<?php admin_footer();
