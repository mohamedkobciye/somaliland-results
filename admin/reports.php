<?php
declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';
$u = require_perm('reports');

const REPORT_TYPES = [
    'national' => 'National examination performance',
    'region'   => 'Results by region',
    'district' => 'Results by district',
    'school'   => 'Results by school',
    'subject'  => 'Subject performance analysis',
    'top'      => 'Best-performing students',
    'years'    => 'Examination statistics by year',
];

function pct($a, $b): ?float { return $b > 0 ? round(100 * $a / $b, 2) : null; }

/** Returns [headers, rows, barColumnIndex|null] for the chosen report. */
function build_report(string $type, ?array $exam, array $src): array
{
    $pass = $exam ? (float)$exam['pass_percentage'] : 50.0;
    $joins = ' FROM registrations r JOIN students s ON s.id = r.student_id JOIN schools sc ON sc.id = s.school_id JOIN districts d ON d.id = sc.district_id
               JOIN regions rg ON rg.id = d.region_id LEFT JOIN result_summaries rs ON rs.registration_id = r.id';
    $agg = "COUNT(r.id) AS cands, COALESCE(SUM(rs.status IN ('PASS','FAIL')),0) AS comp, COALESCE(SUM(rs.status='PASS'),0) AS pass, COALESCE(SUM(rs.status='FAIL'),0) AS fail,
            COALESCE(SUM(rs.status IS NULL OR rs.status='INCOMPLETE'),0) AS inc, AVG(CASE WHEN rs.status IN ('PASS','FAIL') THEN rs.percentage END) AS avgp,
            MAX(CASE WHEN rs.status IN ('PASS','FAIL') THEN rs.percentage END) AS maxp";

    if (in_array($type, ['region', 'district', 'school'], true) && $exam) {
        [$w, $p] = geo_filter_sql($src);
        $cfg = [
            'region'   => ['rg.name AS c1, NULL AS c2, NULL AS c3', 'rg.id', ['Region']],
            'district' => ['d.name AS c1, rg.name AS c2, NULL AS c3', 'd.id', ['District', 'Region']],
            'school'   => ['sc.name AS c1, d.name AS c2, rg.name AS c3', 'sc.id', ['School', 'District', 'Region']],
        ][$type];
        $rows = db_all("SELECT {$cfg[0]}, $agg $joins WHERE r.exam_id = ?" . $w . " GROUP BY {$cfg[1]} ORDER BY c1", array_merge([$exam['id']], $p));
        $headers = array_merge($cfg[2], ['Candidates', 'Complete', 'Passed', 'Failed', 'Pass %', 'Fail %', 'Average %', 'Highest %', 'Incomplete']);
        $n = count($cfg[2]); $out = [];
        foreach ($rows as $r) {
            $line = array_slice([$r['c1'], $r['c2'], $r['c3']], 0, $n);
            $out[] = array_merge($line, [(int)$r['cands'], (int)$r['comp'], (int)$r['pass'], (int)$r['fail'], pct($r['pass'], $r['comp']), pct($r['fail'], $r['comp']),
                $r['avgp'] === null ? null : round((float)$r['avgp'], 2), $r['maxp'] === null ? null : (float)$r['maxp'], (int)$r['inc']]);
        }
        return [$headers, $out, $n + 4];
    }

    if ($type === 'national' && $exam) {
        [$w, $p] = geo_filter_sql($src);
        $pr = array_merge([$exam['id']], $p);
        $t = db_one("SELECT $agg, SUM(s.gender='M') AS males, SUM(s.gender='F') AS females,
                MIN(CASE WHEN rs.status IN ('PASS','FAIL') THEN rs.percentage END) AS minp,
                SUM(s.gender='M' AND rs.status='PASS') AS mpass, SUM(s.gender='M' AND rs.status IN ('PASS','FAIL')) AS mcomp,
                SUM(s.gender='F' AND rs.status='PASS') AS fpass, SUM(s.gender='F' AND rs.status IN ('PASS','FAIL')) AS fcomp $joins WHERE r.exam_id = ?" . $w, $pr);
        $rows = [
            ['Registered candidates', (int)$t['cands'], null], ['Candidates with complete results', (int)$t['comp'], null],
            ['Candidates with incomplete results', (int)$t['inc'], null], ['Passed', (int)$t['pass'], pct($t['pass'], $t['comp'])],
            ['Failed', (int)$t['fail'], pct($t['fail'], $t['comp'])], ['Average percentage', $t['avgp'] === null ? null : round((float)$t['avgp'], 2), null],
            ['Highest percentage', $t['maxp'] === null ? null : (float)$t['maxp'], null], ['Lowest percentage', $t['minp'] === null ? null : (float)$t['minp'], null],
            ['Male candidates', (int)$t['males'], null], ['Female candidates', (int)$t['females'], null],
            ['Male pass rate', null, pct($t['mpass'], $t['mcomp'])], ['Female pass rate', null, pct($t['fpass'], $t['fcomp'])],
        ];
        $grades = db_all("SELECT rs.grade, COUNT(*) AS n $joins WHERE r.exam_id = ? AND rs.status IN ('PASS','FAIL')" . $w . ' GROUP BY rs.grade', $pr);
        $gm = array_column($grades, 'n', 'grade');
        foreach (exam_scale((int)$exam['id']) as $g) { $n = (int)($gm[$g['grade']] ?? 0); $rows[] = ['Grade ' . $g['grade'] . ' (' . $g['description'] . ')', $n, pct($n, $t['comp'])]; }
        return [['Indicator', 'Value', 'Percent'], $rows, null];
    }

    if ($type === 'subject' && $exam) {
        [$w, $p] = geo_filter_sql($src);
        $rows = db_all("SELECT sub.code, sub.name, es.max_marks,
                SUM(m.entry_status IN ('scored','absent')) AS sat, SUM(m.entry_status = 'absent') AS absent,
                AVG(CASE WHEN m.entry_status = 'scored' THEN m.marks_obtained END) AS avgm,
                AVG(CASE WHEN m.entry_status = 'scored' THEN 100 * m.marks_obtained / es.max_marks END) AS avgp,
                MAX(CASE WHEN m.entry_status = 'scored' THEN m.marks_obtained END) AS hi, MIN(CASE WHEN m.entry_status = 'scored' THEN m.marks_obtained END) AS lo,
                SUM(m.entry_status = 'scored' AND 100 * m.marks_obtained / es.max_marks >= ?) AS passed
            FROM marks m JOIN exam_subjects es ON es.id = m.exam_subject_id JOIN subjects sub ON sub.id = es.subject_id"
            // geography tables are only joined when a scope/filter needs them (much faster for national reports)
            . ($w !== '' ? ' JOIN registrations r ON r.id = m.registration_id JOIN students s ON s.id = r.student_id JOIN schools sc ON sc.id = s.school_id JOIN districts d ON d.id = sc.district_id' : '')
            . " WHERE es.exam_id = ?" . $w . ' GROUP BY es.id ORDER BY es.sort_order, sub.name', array_merge([$pass, $exam['id']], $p));
        $out = [];
        foreach ($rows as $r) {
            $out[] = [$r['code'], $r['name'], (float)$r['max_marks'], (int)$r['sat'], (int)$r['absent'], $r['avgm'] === null ? null : round((float)$r['avgm'], 2),
                $r['avgp'] === null ? null : round((float)$r['avgp'], 2), $r['hi'] === null ? null : (float)$r['hi'], $r['lo'] === null ? null : (float)$r['lo'], pct($r['passed'], $r['sat'])];
        }
        return [['Code', 'Subject', 'Max marks', 'Candidates sat', 'Absent', 'Average mark', 'Average %', 'Highest', 'Lowest', 'Pass rate %'], $out, 9];
    }

    if ($type === 'top' && $exam) {
        [$w, $p] = geo_filter_sql($src);
        $limit = (int)($src['limit'] ?? 20);
        if (!in_array($limit, [10, 20, 50, 100, 500], true)) { $limit = 20; }
        $rows = db_all("SELECT r.roll_number, s.full_name, s.gender, sc.name AS school, d.name AS district, rg.name AS region, rs.total_obtained, rs.total_max, rs.percentage, rs.grade
            $joins WHERE r.exam_id = ? AND rs.status IN ('PASS','FAIL')" . $w . " ORDER BY rs.percentage DESC, rs.total_obtained DESC, r.roll_number LIMIT $limit", array_merge([$exam['id']], $p));
        $out = [];
        foreach ($rows as $i => $r) { $out[] = [$i + 1, $r['roll_number'], $r['full_name'], $r['gender'], $r['school'], $r['district'], $r['region'], (float)$r['total_obtained'], (float)$r['total_max'], (float)$r['percentage'], $r['grade']]; }
        return [['Rank', 'Roll number', 'Name', 'Sex', 'School', 'District', 'Region', 'Total', 'Maximum', 'Percentage', 'Grade'], $out, null];
    }

    if ($type === 'years') {
        [$w, $p] = scope_sql();
        $rows = db_all("SELECT y.year, e.session_name, e.is_published, $agg FROM exams e JOIN exam_years y ON y.id = e.exam_year_id
            LEFT JOIN registrations r ON r.exam_id = e.id LEFT JOIN students s ON s.id = r.student_id LEFT JOIN schools sc ON sc.id = s.school_id LEFT JOIN districts d ON d.id = sc.district_id
            LEFT JOIN result_summaries rs ON rs.registration_id = r.id WHERE (r.id IS NULL OR 1=1" . $w . ') GROUP BY e.id ORDER BY y.year DESC, e.id DESC', $p);
        $out = [];
        foreach ($rows as $r) {
            $out[] = [(int)$r['year'], $r['session_name'], $r['is_published'] ? 'Published' : 'Unpublished', (int)$r['cands'], (int)$r['pass'], (int)$r['fail'], pct($r['pass'], $r['comp']),
                $r['avgp'] === null ? null : round((float)$r['avgp'], 2), $r['maxp'] === null ? null : (float)$r['maxp'], (int)$r['inc']];
        }
        return [['Year', 'Session', 'Status', 'Candidates', 'Passed', 'Failed', 'Pass %', 'Average %', 'Highest %', 'Incomplete'], $out, 6];
    }
    return [[], [], null];
}

$type = array_key_exists($_GET['type'] ?? '', REPORT_TYPES) ? $_GET['type'] : 'national';
$examId = get_int('exam_id');
$exams = exams_list();
if (!$examId && $exams && $type !== 'years') { $examId = (int)$exams[0]['id']; }
$exam = $examId ? get_exam($examId) : null;
$needsExam = $type !== 'years';
$title = REPORT_TYPES[$type] . ($exam && $needsExam ? ' - ' . exam_label($exam) : '');
[$headers, $rows, $barCol] = ($exam || !$needsExam) ? build_report($type, $exam, $_GET) : [[], [], null];

// filter description for printed/exported report
$filterTxt = [];
foreach (['region_id' => 'regions', 'district_id' => 'districts', 'school_id' => 'schools'] as $k => $tbl) {
    if (!empty($_GET[$k]) && ($nm = db_val("SELECT name FROM $tbl WHERE id = ?", [(int)$_GET[$k]]))) { $filterTxt[] = ucfirst(rtrim($tbl, 's')) . ': ' . $nm; }
}
if ($u['role'] === 'regional_officer') { $filterTxt[] = 'Region: ' . $u['region_name']; }
if ($u['role'] === 'school_officer') { $filterTxt[] = 'School: ' . $u['school_name']; }

if (($_GET['export'] ?? '') === 'xlsx' && $rows) {
    audit('report_exported', 'report', $type, $title);
    xlsx_download('report_' . $type . ($exam ? '_' . $exam['year'] : '') . '.xlsx', ['Report' => [
        'title' => cfg('app.ministry') . ' - ' . $title . ($filterTxt ? ' (' . implode('; ', $filterTxt) . ')' : ''), 'headers' => $headers, 'rows' => $rows]]);
}

function report_table(array $headers, array $rows, ?int $barCol): string
{
    $h = '<div class="table-responsive"><table class="table table-sm table-striped align-middle mb-0"><thead><tr>';
    foreach ($headers as $x) { $h .= '<th>' . e($x) . '</th>'; }
    $h .= '</tr></thead><tbody>';
    foreach ($rows as $r) {
        $h .= '<tr>';
        foreach ($r as $i => $v) {
            $isNum = is_int($v) || is_float($v);
            $cell = $v === null ? '-' : ($isNum ? (is_float($v) ? fmt_num($v) : (string)$v) : (string)$v);
            if ($i === $barCol && $v !== null) {
                $h .= '<td style="min-width:140px"><div class="d-flex align-items-center gap-2"><div class="bar flex-grow-1"><i style="width:' . max(0, min(100, (float)$v)) . '%"></i></div><span class="small">' . e($cell) . '</span></div></td>';
            } else {
                $h .= '<td class="' . ($isNum ? 'text-end' : '') . '">' . e($cell) . '</td>';
            }
        }
        $h .= '</tr>';
    }
    if (!$rows) { $h .= '<tr><td colspan="' . max(1, count($headers)) . '" class="text-center text-muted py-4">No data for this selection.</td></tr>'; }
    return $h . '</tbody></table></div>';
}

// ---- print / PDF view
if (!empty($_GET['print'])) {
    page_head($title, 'print-report');
    ?>
    <div class="container-fluid p-4">
      <div class="text-center mb-3 no-print"><button class="btn btn-navy" data-print type="button"><i class="bi bi-printer"></i> Print / Save as PDF</button>
        <a class="btn btn-outline-secondary" href="?<?= e(http_build_query(array_diff_key($_GET, ['print' => 1, 'autoprint' => 1]))) ?>">Back</a></div>
      <div class="slip-head"><img src="<?= e(asset('img/logo.png')) ?>" alt=""><div class="t"><h1><?= e(cfg('app.country')) ?></h1><h1><?= e(cfg('app.ministry')) ?></h1><h2><?= e(cfg('app.name')) ?></h2></div><img src="<?= e(asset('img/logo.png')) ?>" alt="" style="visibility:hidden"></div>
      <h4 class="text-navy"><?= e($title) ?></h4>
      <?php if ($filterTxt): ?><div class="small text-muted mb-2"><?= e(implode(' | ', $filterTxt)) ?></div><?php endif; ?>
      <?= report_table($headers, $rows, $barCol) ?>
      <div class="small text-muted mt-3">Generated <?= e(date('d M Y H:i')) ?> by <?= e($u['full_name']) ?> (<?= e(role_label($u['role'])) ?>). <?= $exam && !$exam['is_published'] ? '<strong>Unpublished (provisional) data.</strong>' : '' ?></div>
    </div>
    <?php page_foot(); exit;
}

admin_header('Reports & analytics');
$qs = array_merge($_GET, ['type' => $type, 'exam_id' => $examId]);
?>
<div class="panel mb-3"><div class="panel-b">
  <form method="get" class="row g-2 align-items-end" data-geo-root>
    <div class="col-md-3"><label class="form-label small mb-1">Report</label><select name="type" class="form-select form-select-sm"><?php foreach (REPORT_TYPES as $k => $l): ?><option value="<?= $k ?>" <?= $type === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></div>
    <div class="col-md-3"><label class="form-label small mb-1">Examination</label><select name="exam_id" class="form-select form-select-sm"><?= exam_options($examId, $exams) ?></select></div>
    <?php if ($type === 'top'): ?><div class="col-md-1"><label class="form-label small mb-1">Top</label><select name="limit" class="form-select form-select-sm"><?php foreach ([10, 20, 50, 100, 500] as $n): ?><option <?= (int)($_GET['limit'] ?? 20) === $n ? 'selected' : '' ?>><?= $n ?></option><?php endforeach; ?></select></div><?php endif; ?>
    <?= geo_selects($_GET, true, 'col-md-2') ?>
    <div class="col-12 d-flex flex-wrap gap-2">
      <button class="btn btn-navy btn-sm"><i class="bi bi-play-fill"></i> Generate</button>
      <?php if ($rows): ?>
      <a class="btn btn-outline-success btn-sm" href="?<?= e(http_build_query(array_merge($qs, ['export' => 'xlsx']))) ?>"><i class="bi bi-file-earmark-excel"></i> Export Excel</a>
      <a class="btn btn-outline-danger btn-sm" href="?<?= e(http_build_query(array_merge($qs, ['print' => 1, 'autoprint' => 1]))) ?>" target="_blank"><i class="bi bi-file-earmark-pdf"></i> Export PDF</a>
      <?php endif; ?>
    </div>
  </form></div></div>

<div class="panel">
  <div class="panel-h"><?= e($title) ?><?php if ($exam && !$exam['is_published'] && $needsExam): ?><span class="badge text-bg-warning">Provisional - exam not published</span><?php endif; ?></div>
  <?php if ($filterTxt): ?><div class="px-3 pt-2 small text-muted"><?= e(implode(' | ', $filterTxt)) ?></div><?php endif; ?>
  <?= report_table($headers, $rows, $barCol) ?>
</div>
<?php admin_footer();
