<?php
declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';
$u = require_perm('marks');

// ---- single result preview (as the student would see it)
if (isset($_GET['view'])) {
    $reg = registration_in_scope((int)$_GET['view']) ?? not_found();
    $r = result_fetch((int)$reg['id'], false) ?? not_found();
    admin_header('Result preview');
    ?>
    <div class="d-flex gap-2 mb-3 no-print"><a class="btn btn-outline-secondary btn-sm" href="javascript:history.back()">&larr; Back</a>
      <?php if ($r['complete']): ?><button class="btn btn-navy btn-sm" data-print type="button"><i class="bi bi-printer"></i> Print slip</button><?php endif; ?>
      <span class="ms-auto"><?= $r['is_published'] ? '<span class="badge text-bg-success">Published - visible to public</span>' : '<span class="badge text-bg-warning">Unpublished - not visible to public</span>' ?></span></div>
    <?php if (!$r['complete']): ?>
      <div class="alert alert-warning"><i class="bi bi-hourglass-split"></i> Incomplete: <?= (int)$r['pending_count'] ?> subject(s) still pending. Students will see a "not complete" notice.</div>
      <div class="panel"><div class="panel-b"><?= result_student_block($r) ?><?= result_subjects_table($r) ?></div></div>
    <?php else: echo result_slip_html($r); endif;
    admin_footer(); exit;
}

$examId = get_int('exam_id'); $exam = $examId ? get_exam($examId) : null;
$status = in_array($_GET['status'] ?? '', ['PASS', 'FAIL', 'INCOMPLETE'], true) ? $_GET['status'] : '';
$q = trim((string)($_GET['q'] ?? ''));
$rows = []; $pg = null; $sum = null;
if ($exam) {
    [$w, $p] = geo_filter_sql($_GET); $params = array_merge([$examId], $p);
    if ($status) { $w .= ' AND COALESCE(rs.status, "INCOMPLETE") = ?'; $params[] = $status; }
    if ($q !== '') { $like = '%' . addcslashes($q, '%_\\') . '%'; $w .= ' AND (s.full_name LIKE ? OR r.roll_number LIKE ?)'; $params[] = $like; $params[] = $like; }
    $from = ' FROM registrations r JOIN students s ON s.id = r.student_id JOIN schools sc ON sc.id = s.school_id JOIN districts d ON d.id = sc.district_id JOIN regions rg ON rg.id = d.region_id
              LEFT JOIN result_summaries rs ON rs.registration_id = r.id WHERE r.exam_id = ?' . $w;
    $sum = db_one("SELECT COUNT(*) AS n, SUM(rs.status='PASS') AS pass, SUM(rs.status='FAIL') AS fail, SUM(rs.status='INCOMPLETE' OR rs.status IS NULL) AS inc" . $from, $params);
    $sel = 'SELECT r.id, r.roll_number, s.full_name, s.gender, sc.name AS school, d.name AS district, rg.name AS region, rs.total_obtained, rs.total_max, rs.percentage, rs.grade, COALESCE(rs.status, "INCOMPLETE") AS status' . $from . ' ORDER BY r.roll_number';

    if (($_GET['export'] ?? '') === 'xlsx') {
        $all = db_all($sel . ' LIMIT 50000', $params);
        $out = array_map(fn($r) => [$r['roll_number'], $r['full_name'], $r['gender'], $r['school'], $r['district'], $r['region'],
            $r['status'] === 'INCOMPLETE' ? '' : (float)$r['total_obtained'], $r['status'] === 'INCOMPLETE' ? '' : (float)$r['total_max'],
            $r['status'] === 'INCOMPLETE' ? '' : (float)$r['percentage'], $r['status'] === 'INCOMPLETE' ? '' : $r['grade'], $r['status']], $all);
        audit('results_exported', 'exam', $examId, count($all) . ' rows');
        xlsx_download('results_' . $exam['year'] . '.xlsx', ['Results' => ['title' => cfg('app.ministry') . ' - Results ' . exam_label($exam),
            'headers' => ['Roll number', 'Name', 'Sex', 'School', 'District', 'Region', 'Total obtained', 'Total maximum', 'Percentage', 'Grade', 'Status'], 'rows' => $out]]);
    }
    $pg = paginate((int)$sum['n'], 25, get_int('page', 1));
    $rows = db_all($sel . ' LIMIT ' . $pg['per'] . ' OFFSET ' . $pg['offset'], $params);
}
admin_header('Results & preview', 'marks');
?>
<div class="panel mb-3"><div class="panel-b">
  <form method="get" class="row g-2 align-items-end" data-geo-root>
    <div class="col-md-3"><label class="form-label small mb-1">Examination</label><select name="exam_id" class="form-select form-select-sm" required><option value="">Select</option><?= exam_options($examId, exams_list()) ?></select></div>
    <div class="col-md-2"><label class="form-label small mb-1">Status</label><select name="status" class="form-select form-select-sm"><option value="">All</option>
      <?php foreach (['PASS' => 'Pass', 'FAIL' => 'Fail', 'INCOMPLETE' => 'Incomplete'] as $k => $l): ?><option value="<?= $k ?>" <?= $status === $k ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select></div>
    <div class="col-md-3"><label class="form-label small mb-1">Roll number / name</label><input class="form-control form-control-sm" name="q" value="<?= e($q) ?>"></div>
    <?= geo_selects($_GET, true, 'col-md-3') ?>
    <div class="col-12 d-flex gap-2"><button class="btn btn-navy btn-sm">Filter</button>
      <?php if ($exam): ?><a class="btn btn-outline-success btn-sm" href="?<?= e(http_build_query(array_merge($_GET, ['export' => 'xlsx', 'page' => null]))) ?>"><i class="bi bi-file-earmark-excel"></i> Export Excel</a><?php endif; ?></div>
  </form></div></div>
<?php if ($exam): ?>
<div class="row g-3 mb-3">
  <?php foreach ([['Candidates', $sum['n'], ''], ['Passed', $sum['pass'], 'g'], ['Failed', $sum['fail'], 'o'], ['Incomplete', $sum['inc'], '']] as [$l, $n, $c]): ?>
    <div class="col-6 col-lg-3"><div class="stat-card"><div class="num"><?= number_format((int)$n) ?></div><div class="lbl"><?= $l ?></div></div></div>
  <?php endforeach; ?></div>
<div class="panel"><div class="table-responsive"><table class="table table-hover align-middle mb-0">
  <thead><tr><th>Roll no.</th><th>Name</th><th>School</th><th>District</th><th class="text-end">Total</th><th class="text-end">%</th><th>Grade</th><th>Status</th><th></th></tr></thead><tbody>
  <?php foreach ($rows as $r): $done = $r['status'] !== 'INCOMPLETE'; ?>
    <tr><td class="fw-semibold"><?= e($r['roll_number']) ?></td><td><?= e($r['full_name']) ?></td><td><?= e($r['school']) ?></td><td><?= e($r['district']) ?></td>
      <td class="text-end"><?= $done ? e(fmt_num($r['total_obtained'])) . '/' . e(fmt_num($r['total_max'])) : '-' ?></td><td class="text-end"><?= $done ? e(fmt_num($r['percentage'])) : '-' ?></td>
      <td><?= $done ? grade_pill($r['grade']) : '' ?></td>
      <td><?= match ($r['status']) { 'PASS' => '<span class="badge text-bg-success">PASS</span>', 'FAIL' => '<span class="badge text-bg-danger">FAIL</span>', default => '<span class="badge text-bg-secondary">Incomplete</span>' } ?></td>
      <td class="text-end"><a class="btn btn-sm btn-outline-primary" href="?view=<?= (int)$r['id'] ?>">Preview</a></td></tr>
  <?php endforeach; if (!$rows): ?><tr><td colspan="9" class="text-center text-muted py-4">No results match.</td></tr><?php endif; ?></tbody></table></div>
  <div class="panel-b pb-0 pager"><?= pager_html($pg) ?></div></div>
<?php endif; admin_footer();
