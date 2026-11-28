<?php
declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';
$u = require_perm('students');

$report = null;
$openExams = array_values(array_filter(exams_list(), fn($e) => !$e['is_published']));

function map_gender(string $g): ?string
{
    $g = mb_strtolower(trim($g));
    if (in_array($g, ['m', 'male', 'lab', 'ragga', 'boy'], true)) { return 'M'; }
    if (in_array($g, ['f', 'female', 'dheddig', 'gabar', 'girl'], true)) { return 'F'; }
    return null;
}

if (is_post()) {
    csrf_verify();
    @set_time_limit(600);
    try {
        $examId = post_int('exam_id');
        $exam = get_exam($examId);
        if (!$exam || $exam['is_published']) { throw new RuntimeException('Select an unpublished examination.'); }
        $dry = isset($_POST['dry_run']);
        [$headers, $rows] = read_tabular($_FILES['file'] ?? []);
        foreach (['roll_number', 'full_name', 'gender', 'school_code'] as $need) {
            if (!in_array($need, $headers, true)) { throw new RuntimeException("Missing required column: $need"); }
        }
        // school code => id (within the user's scope)
        [$sw, $sp] = scope_sql();
        $schoolMap = [];
        foreach (db_all('SELECT sc.id, sc.code FROM schools sc JOIN districts d ON d.id = sc.district_id WHERE 1=1' . $sw, $sp) as $s) { $schoolMap[strtoupper($s['code'])] = (int)$s['id']; }

        $pdo = db();
        $pdo->beginTransaction();
        $insS = $pdo->prepare('INSERT INTO students (full_name, gender, date_of_birth, school_id, created_by) VALUES (?,?,?,?,?)');
        $insR = $pdo->prepare('INSERT INTO registrations (exam_id, student_id, roll_number) VALUES (?,?,?)');
        $chk = $pdo->prepare('SELECT 1 FROM registrations WHERE exam_id = ? AND roll_number = ?');
        $ok = 0; $errors = []; $seen = [];
        foreach ($rows as $i => $row) {
            $line = $i + 2;
            $roll = normalize_roll($row['roll_number'] ?? '');
            $name = preg_replace('/\s+/', ' ', trim($row['full_name'] ?? ''));
            $g = map_gender($row['gender'] ?? '');
            $sid = $schoolMap[strtoupper(trim($row['school_code'] ?? ''))] ?? null;
            $dob = trim($row['date_of_birth'] ?? '');
            $why = null;
            if (!valid_roll($roll)) { $why = 'invalid roll number'; }
            elseif (mb_strlen($name) < 3) { $why = 'missing name'; }
            elseif (!$g) { $why = 'invalid gender (use M/F)'; }
            elseif (!$sid) { $why = 'unknown school code or outside your authority'; }
            elseif ($dob !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $dob)) { $why = 'date_of_birth must be YYYY-MM-DD'; }
            elseif (isset($seen[$roll])) { $why = 'duplicate roll number in file'; }
            else { $chk->execute([$examId, $roll]); if ($chk->fetchColumn()) { $why = 'roll number already registered'; } }
            if ($why) { $errors[] = "Row $line ($roll): $why"; continue; }
            $seen[$roll] = true;
            $insS->execute([$name, $g, $dob ?: null, $sid, $u['id']]);
            $insR->execute([$examId, (int)$pdo->lastInsertId(), $roll]);
            $ok++;
        }
        if ($dry || $ok === 0) { $pdo->rollBack(); } else { $pdo->commit(); ensure_marks_rows($examId); recompute_results($examId); audit('students_imported', 'exam', $examId, "$ok students imported, " . count($errors) . ' rows rejected'); }
        $report = ['ok' => $ok, 'errors' => $errors, 'dry' => $dry || $ok === 0, 'total' => count($rows)];
    } catch (Throwable $ex) {
        if (db()->inTransaction()) { db()->rollBack(); }
        flash('err', $ex instanceof RuntimeException ? $ex->getMessage() : 'Import failed: ' . (cfg('app.debug') ? $ex->getMessage() : 'unexpected error.'));
        if (!($ex instanceof RuntimeException)) { error_log($ex->getMessage()); }
    }
}
admin_header('Import students');
?>
<div class="row g-3">
  <div class="col-lg-6">
    <div class="panel"><div class="panel-h">Upload Excel or CSV</div><div class="panel-b">
      <form method="post" enctype="multipart/form-data"><?= csrf_field() ?>
        <div class="mb-3"><label class="form-label">Register imported students for examination</label>
          <select name="exam_id" class="form-select" required><option value="">Select examination</option><?= exam_options(post_int('exam_id'), $openExams) ?></select></div>
        <div class="mb-3"><label class="form-label">File (.xlsx or .csv, max <?= (int)cfg('import.max_file_mb') ?> MB)</label>
          <input type="file" name="file" class="form-control" accept=".xlsx,.csv,.txt" required></div>
        <div class="form-check mb-3"><input class="form-check-input" type="checkbox" name="dry_run" id="dry" value="1">
          <label class="form-check-label" for="dry">Validate only (do not save) &mdash; recommended for first upload</label></div>
        <button class="btn btn-navy"><i class="bi bi-upload"></i> Import</button>
      </form>
    </div></div>
  </div>
  <div class="col-lg-6">
    <div class="panel"><div class="panel-h">File format</div><div class="panel-b small">
      <p>First row must contain these column headings:</p>
      <table class="table table-sm table-bordered"><thead><tr><th>roll_number</th><th>full_name</th><th>gender</th><th>school_code</th><th>date_of_birth</th></tr></thead>
        <tbody><tr><td>2026-00101</td><td>Hodan Ahmed Warsame</td><td>F</td><td>HGS001</td><td>2008-04-12</td></tr></tbody></table>
      <ul class="mb-2"><li><code>gender</code>: M or F. <code>date_of_birth</code> is optional (YYYY-MM-DD).</li>
        <li><code>school_code</code> must exist under Administration &gt; Geography.</li>
        <li>Each row creates the student and registers them for the selected examination.</li></ul>
      <a class="btn btn-sm btn-outline-primary" href="template.php?type=students&amp;format=xlsx"><i class="bi bi-file-earmark-excel"></i> Excel template</a>
      <a class="btn btn-sm btn-outline-primary" href="template.php?type=students&amp;format=csv"><i class="bi bi-filetype-csv"></i> CSV template</a>
    </div></div>
  </div>
</div>
<?php if ($report): ?>
<div class="panel mt-3"><div class="panel-h"><?= $report['dry'] ? 'Validation result (nothing saved)' : 'Import complete' ?></div><div class="panel-b">
  <div class="alert alert-<?= $report['errors'] ? 'warning' : 'success' ?>">
    <?= (int)$report['ok'] ?> of <?= (int)$report['total'] ?> rows <?= $report['dry'] ? 'are valid' : 'imported' ?>; <?= count($report['errors']) ?> rejected.
    <?php if ($report['dry'] && $report['ok'] === 0 && !isset($_POST['dry_run'])): ?> Nothing was saved because no valid rows were found.<?php endif; ?>
  </div>
  <?php if ($report['errors']): ?><div style="max-height:320px;overflow:auto"><ul class="small mb-0"><?php foreach (array_slice($report['errors'], 0, 300) as $er): ?><li><?= e($er) ?></li><?php endforeach; ?></ul></div>
    <?php if (count($report['errors']) > 300): ?><div class="small text-muted mt-1">... and <?= count($report['errors']) - 300 ?> more.</div><?php endif; endif; ?>
</div></div>
<?php endif; admin_footer();
