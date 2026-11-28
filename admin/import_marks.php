<?php
declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';
$u = require_perm('marks');
$exams = array_values(array_filter(exams_list(), fn($e) => !$e['is_published']));
$report = null;

if (is_post()) {
    csrf_verify();
    @set_time_limit(600);
    try {
        $examId = post_int('exam_id'); $exam = get_exam($examId);
        if (!$exam || $exam['is_published']) { throw new RuntimeException('Select an unpublished examination.'); }
        $dry = isset($_POST['dry_run']);
        [$headers, $rows] = read_tabular($_FILES['file'] ?? []);
        if (!in_array('roll_number', $headers, true)) { throw new RuntimeException('Missing required column: roll_number'); }
        $subs = [];
        foreach (db_all('SELECT es.id, sub.code FROM exam_subjects es JOIN subjects sub ON sub.id = es.subject_id WHERE es.exam_id = ?', [$examId]) as $s) { $subs[strtolower($s['code'])] = (int)$s['id']; }
        $cols = array_values(array_filter($headers, fn($h) => isset($subs[$h])));
        if (!$cols) { throw new RuntimeException('No subject columns found. Use the subject codes of this examination as column headings (e.g. ' . strtoupper(implode(', ', array_slice(array_keys($subs), 0, 4))) . ').'); }
        $ignored = array_diff($headers, $cols, ['roll_number', 'student_name', 'full_name', 'name']);

        [$w, $p] = scope_sql();
        $regMap = [];
        foreach (db_all('SELECT r.id, r.roll_number FROM registrations r JOIN students s ON s.id = r.student_id JOIN schools sc ON sc.id = s.school_id JOIN districts d ON d.id = sc.district_id WHERE r.exam_id = ?' . $w, array_merge([$examId], $p)) as $r) {
            $regMap[$r['roll_number']] = (int)$r['id'];
        }
        $pdo = db(); $pdo->beginTransaction();
        $changed = 0; $same = 0; $errors = []; $touched = []; $rowsOk = 0;
        foreach ($rows as $i => $row) {
            $line = $i + 2; $roll = normalize_roll($row['roll_number'] ?? '');
            $rid = $regMap[$roll] ?? null;
            if (!$rid) { $errors[] = "Row $line: roll number '$roll' not found for this examination (or outside your authority)"; continue; }
            $rowOk = true;
            foreach ($cols as $c) {
                $raw = $row[$c] ?? '';
                if (trim($raw) === '') { continue; }               // blank = leave unchanged
                [$did, $err] = marks_apply($rid, $subs[$c], $raw, 'import', 'Excel/CSV import');
                if ($err) { $errors[] = "Row $line ($roll) " . strtoupper($c) . ': ' . $err; $rowOk = false; }
                elseif ($did) { $changed++; $touched[$rid] = true; } else { $same++; }
            }
            if ($rowOk) { $rowsOk++; }
        }
        if ($dry) { $pdo->rollBack(); } else { $pdo->commit(); if ($touched) { recompute_results($examId, array_keys($touched)); audit('marks_imported', 'exam', $examId, "$changed mark(s) changed from import; " . count($errors) . ' errors'); } }
        $report = compact('changed', 'same', 'errors', 'dry', 'ignored') + ['rows' => count($rows), 'rowsOk' => $rowsOk];
    } catch (Throwable $ex) {
        if (db()->inTransaction()) { db()->rollBack(); }
        flash('err', $ex instanceof RuntimeException ? $ex->getMessage() : 'Import failed.');
        if (!($ex instanceof RuntimeException)) { error_log($ex->getMessage()); }
    }
}
admin_header('Import marks', 'marks');
$selExam = post_int('exam_id', get_int('exam_id'));
?>
<div class="row g-3">
  <div class="col-lg-6"><div class="panel"><div class="panel-h">Upload marks (Excel or CSV)</div><div class="panel-b">
    <form method="post" enctype="multipart/form-data"><?= csrf_field() ?>
      <div class="mb-3"><label class="form-label">Examination</label><select name="exam_id" class="form-select" required><option value="">Select</option><?= exam_options($selExam, $exams) ?></select></div>
      <div class="mb-3"><label class="form-label">File</label><input type="file" name="file" class="form-control" accept=".xlsx,.csv,.txt" required></div>
      <div class="form-check mb-3"><input class="form-check-input" type="checkbox" name="dry_run" id="d" value="1" checked><label class="form-check-label" for="d">Validate only (do not save)</label></div>
      <button class="btn btn-navy"><i class="bi bi-upload"></i> Process file</button>
    </form></div></div></div>
  <div class="col-lg-6"><div class="panel"><div class="panel-h">How it works</div><div class="panel-b small">
    <ul class="mb-2"><li>Columns: <code>roll_number</code> plus one column per subject, headed by the <strong>subject code</strong> (SOM, MAT, ...).</li>
      <li>Cells: a number (0 to the subject maximum), <code>A</code> for absent, <code>-</code> for subject not taken.</li>
      <li><strong>Blank cells are ignored</strong> (existing marks are left unchanged).</li>
      <li>Every change is written to the mark audit history. Published exams cannot be imported into.</li></ul>
    <?php if ($selExam): ?><a class="btn btn-sm btn-outline-primary" href="template.php?type=marks&amp;format=xlsx&amp;exam_id=<?= $selExam ?>"><i class="bi bi-file-earmark-excel"></i> Download marks sheet for this exam</a><?php else: ?>
    Pick an examination on the <a href="marks.php">Enter Marks</a> page to download a pre-filled marks sheet.<?php endif; ?>
  </div></div></div>
</div>
<?php if ($report): ?>
<div class="panel mt-3"><div class="panel-h"><?= $report['dry'] ? 'Validation result (nothing saved)' : 'Import complete' ?></div><div class="panel-b">
  <div class="alert alert-<?= $report['errors'] ? 'warning' : 'success' ?>">
    <?= $report['rows'] ?> row(s) read &middot; <?= $report['changed'] ?> mark(s) <?= $report['dry'] ? 'would change' : 'updated' ?> &middot; <?= $report['same'] ?> unchanged &middot; <?= count($report['errors']) ?> problem(s).
    <?php if ($report['ignored']): ?><br><small>Ignored columns: <?= e(implode(', ', $report['ignored'])) ?></small><?php endif; ?></div>
  <?php if ($report['errors']): ?><div style="max-height:320px;overflow:auto"><ul class="small mb-0"><?php foreach (array_slice($report['errors'], 0, 300) as $er): ?><li><?= e($er) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
</div></div>
<?php endif; admin_footer();
