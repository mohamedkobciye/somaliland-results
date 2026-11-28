<?php
declare(strict_types=1);
/** Fetching and rendering a single student's result (public view, printable slip, admin preview). */

function normalize_roll(string $s): string { return strtoupper(preg_replace('/\s+/', '', $s)); }
function valid_roll(string $s): bool { return (bool)preg_match('/^[A-Z0-9][A-Z0-9\/\-]{2,19}$/', $s); }

/** Returns the full result structure for a registration, or null. */
function result_fetch(int $regId, bool $requirePublished = true): ?array
{
    $r = db_one(
        'SELECT r.id, r.roll_number, s.full_name, s.gender, sc.name AS school, sc.code AS school_code, d.name AS district, rg.name AS region,
                e.id AS exam_id, e.session_name, e.exam_type, e.pass_percentage, e.is_published, e.published_at, y.year,
                rs.total_obtained, rs.total_max, rs.percentage, rs.grade, rs.status, rs.pending_count, rs.subjects_count
           FROM registrations r
           JOIN students s ON s.id = r.student_id
           JOIN schools sc ON sc.id = s.school_id
           JOIN districts d ON d.id = sc.district_id
           JOIN regions rg ON rg.id = d.region_id
           JOIN exams e ON e.id = r.exam_id
           JOIN exam_years y ON y.id = e.exam_year_id
           LEFT JOIN result_summaries rs ON rs.registration_id = r.id
          WHERE r.id = ?', [$regId]);
    if (!$r || ($requirePublished && !$r['is_published'])) { return null; }
    $scale = exam_scale((int)$r['exam_id']);
    $rows = db_all(
        "SELECT sub.code, sub.name, es.max_marks, m.marks_obtained, m.entry_status
           FROM marks m JOIN exam_subjects es ON es.id = m.exam_subject_id JOIN subjects sub ON sub.id = es.subject_id
          WHERE m.registration_id = ? AND m.entry_status <> 'not_taken' ORDER BY es.sort_order, sub.name", [$regId]);
    foreach ($rows as &$x) {
        if ($x['entry_status'] === 'scored') {
            $x['grade'] = grade_for_pct(round(100 * (float)$x['marks_obtained'] / (float)$x['max_marks'], 2), $scale);
        } elseif ($x['entry_status'] === 'absent') {
            $x['grade'] = 'ABS';
        } else {
            $x['grade'] = '-';
        }
    }
    unset($x);
    $r['subjects'] = $rows;
    $r['scale'] = $scale;
    $r['complete'] = $r['status'] && $r['status'] !== 'INCOMPLETE';
    return $r;
}

function result_student_block(array $r): string
{
    ob_start(); ?>
<dl class="row kv mb-0">
  <div class="col-md-6"><dt>Student name</dt><dd><?= e($r['full_name']) ?></dd></div>
  <div class="col-md-6"><dt>Roll number</dt><dd><?= e($r['roll_number']) ?></dd></div>
  <div class="col-md-6"><dt>School</dt><dd><?= e($r['school']) ?></dd></div>
  <div class="col-md-3 col-6"><dt>Region</dt><dd><?= e($r['region']) ?></dd></div>
  <div class="col-md-3 col-6"><dt>District</dt><dd><?= e($r['district']) ?></dd></div>
  <div class="col-md-3 col-6"><dt>Examination year</dt><dd><?= e($r['year']) ?></dd></div>
  <div class="col-md-9 col-6"><dt>Examination type</dt><dd><?= e($r['exam_type']) ?> <span class="text-muted fw-normal">(<?= e($r['session_name']) ?>)</span></dd></div>
</dl>
<?php return ob_get_clean();
}

function result_subjects_table(array $r): string
{
    ob_start(); ?>
<div class="table-responsive">
<table class="table table-bordered table-sm align-middle mb-0">
  <thead><tr><th>#</th><th>Subject code</th><th>Subject</th><th class="text-end">Marks obtained</th><th class="text-end">Maximum marks</th><th class="text-center">Grade</th></tr></thead>
  <tbody>
  <?php foreach ($r['subjects'] as $i => $s): ?>
    <tr>
      <td><?= $i + 1 ?></td><td><?= e($s['code']) ?></td><td><?= e($s['name']) ?></td>
      <td class="text-end"><?= $s['entry_status'] === 'absent' ? 'Absent' : ($s['entry_status'] === 'scored' ? e(fmt_num($s['marks_obtained'])) : '-') ?></td>
      <td class="text-end"><?= e(fmt_num($s['max_marks'])) ?></td>
      <td class="text-center"><?= grade_pill($s['grade']) ?></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
</div>
<?php return ob_get_clean();
}

function result_summary_block(array $r): string
{
    $pass = $r['status'] === 'PASS';
    ob_start(); ?>
<div class="summary-box">
  <div class="row g-3 text-center align-items-center">
    <div class="col-6 col-md-3"><div class="text-muted small">Total marks obtained</div><div class="big"><?= e(fmt_num($r['total_obtained'])) ?></div></div>
    <div class="col-6 col-md-3"><div class="text-muted small">Maximum possible marks</div><div class="big"><?= e(fmt_num($r['total_max'])) ?></div></div>
    <div class="col-6 col-md-2"><div class="text-muted small">Overall percentage</div><div class="big"><?= e(fmt_num($r['percentage'])) ?>%</div></div>
    <div class="col-6 col-md-2"><div class="text-muted small">Overall grade</div><div class="big"><?= e($r['grade']) ?></div></div>
    <div class="col-12 col-md-2"><div class="text-muted small mb-1">Examination status</div>
      <span class="badge fs-6 px-3 py-2 <?= $pass ? 'pass-badge' : 'fail-badge' ?>"><?= $pass ? 'PASS' : 'FAIL' ?></span></div>
  </div>
</div>
<?php return ob_get_clean();
}

function result_grade_key(array $r): string
{
    $parts = []; $prev = null;
    foreach ($r['scale'] as $g) {
        $lo = fmt_num($g['min_percent']);
        $parts[] = e($g['grade']) . ': ' . ($prev === null ? "$lo% and above" : "$lo% to below " . fmt_num($prev) . '%');
        $prev = (float)$g['min_percent'];
    }
    return implode(' &nbsp;|&nbsp; ', $parts) . ' &nbsp;|&nbsp; Pass mark: ' . e(fmt_num($r['pass_percentage'])) . '%';
}

/** The printable official slip. */
function result_slip_html(array $r): string
{
    $ref = 'SL-' . $r['year'] . '-' . $r['roll_number'];
    ob_start(); ?>
<div class="slip">
  <div class="watermark"><img src="<?= e(asset('img/logo.png')) ?>" alt=""></div>
  <div class="slip-head">
    <img src="<?= e(asset('img/logo.png')) ?>" alt="">
    <div class="t">
      <h1><?= e(cfg('app.country')) ?></h1>
      <h1><?= e(cfg('app.ministry')) ?></h1>
      <h2><?= e(cfg('app.name')) ?></h2>
    </div>
    <img src="<?= e(asset('img/logo.png')) ?>" alt="" style="visibility:hidden">
  </div>
  <div class="slip-title">EXAMINATION RESULTS SLIP &mdash; <?= e($r['year']) ?></div>
  <?= result_student_block($r) ?>
  <?= result_subjects_table($r) ?>
  <div class="mt-3"><?= result_summary_block($r) ?></div>
  <div class="small text-muted mt-2"><strong>Grading key:</strong> <?= result_grade_key($r) ?></div>
  <div class="slip-foot">
    <div>
      <div>Reference: <strong><?= e($ref) ?></strong></div>
      <div>Printed: <?= e(date('d M Y, H:i')) ?></div>
      <div class="text-muted">Computer-generated slip. Verify at the Ministry portal using the roll number.</div>
    </div>
    <div class="sig">Authorised signature &amp; stamp</div>
  </div>
</div>
<?php return ob_get_clean();
}
