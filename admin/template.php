<?php
declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';
$u = require_perm('students');
$type = $_GET['type'] ?? '';
$fmt = ($_GET['format'] ?? 'xlsx') === 'csv' ? 'csv' : 'xlsx';

if ($type === 'students') {
    $headers = ['roll_number', 'full_name', 'gender', 'school_code', 'date_of_birth'];
    $rows = [['2026-00101', 'Hodan Ahmed Warsame', 'F', 'HGS001', '2008-04-12'], ['2026-00102', 'Axmed Cali Jaamac', 'M', 'HGS001', '']];
    $fmt === 'csv' ? csv_download('students_import_template.csv', $headers, $rows)
                   : xlsx_download('students_import_template.xlsx', ['Students' => ['headers' => $headers, 'rows' => $rows]]);
}
if ($type === 'marks') {
    require_perm('marks');
    $exam = get_exam(get_int('exam_id')) ?? not_found();
    $subs = db_all('SELECT es.id, sub.code FROM exam_subjects es JOIN subjects sub ON sub.id = es.subject_id WHERE es.exam_id = ? ORDER BY es.sort_order, sub.name', [$exam['id']]);
    [$w, $p] = geo_filter_sql($_GET);
    $regs = db_all('SELECT r.id, r.roll_number, s.full_name FROM registrations r JOIN students s ON s.id = r.student_id
        JOIN schools sc ON sc.id = s.school_id JOIN districts d ON d.id = sc.district_id WHERE r.exam_id = ?' . $w . ' ORDER BY r.roll_number', array_merge([$exam['id']], $p));
    $cur = [];
    foreach (db_all('SELECT m.registration_id, m.exam_subject_id, m.marks_obtained, m.entry_status FROM marks m JOIN registrations r ON r.id = m.registration_id WHERE r.exam_id = ?', [$exam['id']]) as $m) {
        $cur[$m['registration_id']][$m['exam_subject_id']] = mark_display($m['entry_status'], $m['marks_obtained']);
    }
    $headers = array_merge(['roll_number', 'student_name'], array_column($subs, 'code'));
    $rows = [];
    foreach ($regs as $r) {
        $line = [$r['roll_number'], $r['full_name']];
        foreach ($subs as $s) { $line[] = $cur[$r['id']][$s['id']] ?? ''; }
        $rows[] = $line;
    }
    $name = 'marks_' . $exam['year'] . '_sheet';
    $fmt === 'csv' ? csv_download("$name.csv", $headers, $rows)
                   : xlsx_download("$name.xlsx", ['Marks' => ['headers' => $headers, 'rows' => $rows]]);
}
not_found();
