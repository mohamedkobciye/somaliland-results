<?php
declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';
$u = require_perm('students');

$q = trim((string)($_GET['q'] ?? ''));
$examId = get_int('exam_id');
[$w, $p] = geo_filter_sql($_GET);
if ($q !== '') {
    $like = '%' . addcslashes($q, '%_\\') . '%';
    $w .= ' AND (s.full_name LIKE ? OR EXISTS (SELECT 1 FROM registrations rr WHERE rr.student_id = s.id AND rr.roll_number LIKE ?))';
    $p[] = $like; $p[] = $like;
}
if ($examId) { $w .= ' AND EXISTS (SELECT 1 FROM registrations rr WHERE rr.student_id = s.id AND rr.exam_id = ?)'; $p[] = $examId; }

$from = ' FROM students s JOIN schools sc ON sc.id = s.school_id JOIN districts d ON d.id = sc.district_id JOIN regions rg ON rg.id = d.region_id WHERE 1=1' . $w;
$total = (int)db_val('SELECT COUNT(*)' . $from, $p);
$pg = paginate($total, 25, get_int('page', 1));
$rows = db_all('SELECT s.id, s.full_name, s.gender, sc.name AS school, d.name AS district, rg.name AS region,
        (SELECT GROUP_CONCAT(CONCAT(y.year, ": ", r.roll_number) ORDER BY y.year DESC SEPARATOR " | ")
           FROM registrations r JOIN exams e ON e.id = r.exam_id JOIN exam_years y ON y.id = e.exam_year_id WHERE r.student_id = s.id) AS rolls'
    . $from . ' ORDER BY s.id DESC LIMIT ' . $pg['per'] . ' OFFSET ' . $pg['offset'], $p);
$exams = exams_list();

admin_header('Students', 'students');
?>
<div class="panel mb-3"><div class="panel-b">
  <form method="get" class="row g-2 align-items-end" data-geo-root>
    <div class="col-md-4"><label class="form-label small mb-1">Search by roll number or name</label>
      <input class="form-control form-control-sm" name="q" value="<?= e($q) ?>" placeholder="Roll number or student name"></div>
    <div class="col-md-4"><label class="form-label small mb-1">Registered for exam</label>
      <select name="exam_id" class="form-select form-select-sm"><option value="">Any</option><?= exam_options($examId, $exams) ?></select></div>
    <?= geo_selects($_GET, true, 'col-md-4') ?>
    <div class="col-12 d-flex gap-2"><button class="btn btn-navy btn-sm"><i class="bi bi-search"></i> Filter</button>
      <a class="btn btn-outline-secondary btn-sm" href="students.php">Reset</a>
      <span class="ms-auto"><a class="btn btn-green btn-sm" href="student_edit.php"><i class="bi bi-plus-lg"></i> Register student</a>
      <a class="btn btn-outline-primary btn-sm" href="import_students.php"><i class="bi bi-upload"></i> Import</a></span></div>
  </form>
</div></div>

<div class="panel">
  <div class="panel-h"><span><?= number_format($total) ?> student(s)</span></div>
  <div class="table-responsive"><table class="table table-hover align-middle mb-0">
    <thead><tr><th>Name</th><th>Sex</th><th>Roll number(s)</th><th>School</th><th>District</th><th>Region</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($rows as $r): ?>
      <tr><td class="fw-semibold"><?= e($r['full_name']) ?></td><td><?= e($r['gender']) ?></td>
        <td class="small"><?= e($r['rolls'] ?? '-') ?></td><td><?= e($r['school']) ?></td><td><?= e($r['district']) ?></td><td><?= e($r['region']) ?></td>
        <td class="text-end"><a class="btn btn-sm btn-outline-primary" href="student_edit.php?id=<?= (int)$r['id'] ?>"><i class="bi bi-pencil"></i> Edit</a></td></tr>
    <?php endforeach; if (!$rows): ?><tr><td colspan="7" class="text-center text-muted py-4">No students found.</td></tr><?php endif; ?>
    </tbody></table></div>
  <div class="panel-b pb-0 pager"><?= pager_html($pg) ?></div>
</div>
<?php admin_footer();
