<?php
declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';
$u = require_perm('exams');
$exam = get_exam(get_int('id')) ?? not_found();
$eid = (int)$exam['id'];
$locked = (bool)$exam['is_published'];

if (is_post()) {
    csrf_verify();
    if ($locked) { flash('err', 'This examination is published and locked. Unpublish it first to change its configuration.'); redirect('admin/exam_view.php?id=' . $eid); }
    $a = post_str('action', 20);
    if ($a === 'details') {
        $pass = (float)str_replace(',', '.', post_str('pass_percentage', 6)); $type = post_str('exam_type', 120); $sess = post_str('session_name', 80);
        if ($pass < 0 || $pass > 100 || $type === '' || $sess === '') { flash('err', 'Check the details: all fields are required and pass % must be 0-100.'); }
        else {
            try {
                db_exec('UPDATE exams SET session_name = ?, exam_type = ?, pass_percentage = ? WHERE id = ?', [$sess, $type, $pass, $eid]);
                recompute_results($eid);
                audit('exam_updated', 'exam', $eid, "pass=$pass type=$type session=$sess");
                flash('ok', 'Examination details saved; results recalculated.');
            } catch (PDOException $ex) { flash('err', 'Another session in this year already uses that name.'); }
        }
    } elseif ($a === 'add_subject') {
        $sid = post_int('subject_id'); $max = (float)str_replace(',', '.', post_str('max_marks', 8));
        if (!$sid || $max <= 0 || $max > 1000) { flash('err', 'Select a subject and enter maximum marks (1-1000).'); }
        else {
            try {
                $order = (int)db_val('SELECT COALESCE(MAX(sort_order), 0) + 1 FROM exam_subjects WHERE exam_id = ?', [$eid]);
                db_exec('INSERT INTO exam_subjects (exam_id, subject_id, max_marks, sort_order) VALUES (?,?,?,?)', [$eid, $sid, $max, $order]);
                ensure_marks_rows($eid); recompute_results($eid);
                audit('exam_subject_added', 'exam', $eid, "subject #$sid max $max");
                flash('ok', 'Subject assigned. Existing candidates now have this subject pending.');
            } catch (PDOException $ex) { flash('err', 'Subject is already assigned.'); }
        }
    } elseif ($a === 'update_subject') {
        $esid = post_int('es_id'); $max = (float)str_replace(',', '.', post_str('max_marks', 8)); $ord = post_int('sort_order');
        $over = (int)db_val("SELECT COUNT(*) FROM marks WHERE exam_subject_id = ? AND entry_status = 'scored' AND marks_obtained > ?", [$esid, $max]);
        if ($max <= 0 || $max > 1000) { flash('err', 'Invalid maximum marks.'); }
        elseif ($over) { flash('err', "$over existing mark(s) exceed the new maximum. Correct them first."); }
        else {
            db_exec('UPDATE exam_subjects SET max_marks = ?, sort_order = ? WHERE id = ? AND exam_id = ?', [$max, $ord, $esid, $eid]);
            recompute_results($eid); audit('exam_subject_updated', 'exam_subject', $esid, "max $max order $ord"); flash('ok', 'Subject updated.');
        }
    } elseif ($a === 'remove_subject') {
        $esid = post_int('es_id');
        if ((int)db_val("SELECT COUNT(*) FROM marks WHERE exam_subject_id = ? AND entry_status <> 'pending'", [$esid]) > 0) { flash('err', 'Marks already exist for this subject, so it cannot be removed.'); }
        else { db_exec('DELETE FROM exam_subjects WHERE id = ? AND exam_id = ?', [$esid, $eid]); recompute_results($eid); audit('exam_subject_removed', 'exam_subject', $esid); flash('ok', 'Subject removed.'); }
    } elseif ($a === 'scale') {
        $g = $_POST['grade'] ?? []; $m = $_POST['min'] ?? []; $d = $_POST['desc'] ?? [];
        $rows = []; $err = null; $grades = []; $mins = [];
        foreach ($g as $i => $grade) {
            $grade = trim((string)$grade); $min = trim((string)($m[$i] ?? ''));
            if ($grade === '' && $min === '') { continue; }
            if ($grade === '' || mb_strlen($grade) > 5 || !is_numeric(str_replace(',', '.', $min))) { $err = 'Each grading row needs a grade (max 5 characters) and a minimum percentage.'; break; }
            $minf = (float)str_replace(',', '.', $min);
            if ($minf < 0 || $minf > 100) { $err = 'Minimum percentages must be between 0 and 100.'; break; }
            if (in_array($grade, $grades, true) || in_array($minf, $mins, true)) { $err = 'Grades and minimum percentages must be unique.'; break; }
            $grades[] = $grade; $mins[] = $minf; $rows[] = [$grade, $minf, mb_substr(trim((string)($d[$i] ?? '')), 0, 60)];
        }
        if (!$err && !in_array(0.0, $mins, true)) { $err = 'One grade must start at 0% so every mark receives a grade.'; }
        if ($err) { flash('err', $err); }
        else {
            $pdo = db(); $pdo->beginTransaction();
            db_exec('DELETE FROM grade_scales WHERE exam_id = ?', [$eid]);
            foreach ($rows as [$gr, $mn, $ds]) { db_exec('INSERT INTO grade_scales (exam_id, grade, min_percent, description) VALUES (?,?,?,?)', [$eid, $gr, $mn, $ds]); }
            $pdo->commit();
            recompute_results($eid);
            audit('grading_scale_updated', 'exam', $eid, json_encode($rows));
            flash('ok', 'Grading scale saved; all grades recalculated.');
        }
    }
    redirect('admin/exam_view.php?id=' . $eid);
}

$subjects = db_all('SELECT es.*, sub.code, sub.name, (SELECT COUNT(*) FROM marks m WHERE m.exam_subject_id = es.id AND m.entry_status <> "pending") AS entered
                      FROM exam_subjects es JOIN subjects sub ON sub.id = es.subject_id WHERE es.exam_id = ? ORDER BY es.sort_order, sub.name', [$eid]);
$assigned = array_column($subjects, 'subject_id');
$available = array_filter(db_all('SELECT id, code, name FROM subjects WHERE is_active = 1 ORDER BY name'), fn($s) => !in_array($s['id'], $assigned));
$scale = exam_scale($eid);
admin_header('Configure: ' . exam_label($exam));
$dis = $locked ? 'disabled' : '';
?>
<?php if ($locked): ?><div class="alert alert-info"><i class="bi bi-lock"></i> This examination is published, so configuration is locked. Unpublish it (Publish Results) to make changes.</div><?php endif; ?>
<div class="row g-3">
  <div class="col-lg-7">
    <div class="panel mb-3"><div class="panel-h">Details</div><div class="panel-b">
      <form method="post" class="row g-3"><?= csrf_field() ?><input type="hidden" name="action" value="details">
        <div class="col-md-5"><label class="form-label small">Session name</label><input class="form-control" name="session_name" value="<?= e($exam['session_name']) ?>" <?= $dis ?>></div>
        <div class="col-md-5"><label class="form-label small">Examination type</label><input class="form-control" name="exam_type" value="<?= e($exam['exam_type']) ?>" <?= $dis ?>></div>
        <div class="col-md-2"><label class="form-label small">Pass %</label><input class="form-control" name="pass_percentage" value="<?= e(fmt_num($exam['pass_percentage'])) ?>" <?= $dis ?>></div>
        <div class="col-12"><button class="btn btn-navy btn-sm" <?= $dis ?>>Save details</button> <a class="btn btn-outline-secondary btn-sm" href="exams.php">Back</a></div>
      </form></div></div>

    <div class="panel"><div class="panel-h">Subjects &amp; maximum marks</div>
      <div class="table-responsive"><table class="table align-middle mb-0"><thead><tr><th>Code</th><th>Subject</th><th>Max marks</th><th>Order</th><th>Entered</th><th></th></tr></thead><tbody>
      <?php foreach ($subjects as $s): ?>
        <?php $f = 'f' . (int)$s['id']; ?>
        <tr>
          <td><form id="<?= $f ?>" method="post"><?= csrf_field() ?><input type="hidden" name="es_id" value="<?= $s['id'] ?>"></form><?= e($s['code']) ?></td><td><?= e($s['name']) ?></td>
          <td><input form="<?= $f ?>" class="form-control form-control-sm" style="width:80px" name="max_marks" value="<?= e(fmt_num($s['max_marks'])) ?>" <?= $dis ?>></td>
          <td><input form="<?= $f ?>" class="form-control form-control-sm" style="width:64px" name="sort_order" value="<?= (int)$s['sort_order'] ?>" <?= $dis ?>></td>
          <td><?= (int)$s['entered'] ?></td>
          <td class="text-nowrap"><button form="<?= $f ?>" class="btn btn-sm btn-outline-primary" name="action" value="update_subject" <?= $dis ?>>Save</button>
            <button form="<?= $f ?>" class="btn btn-sm btn-outline-danger" name="action" value="remove_subject" data-confirm="Remove this subject from the exam?" <?= $dis ?>><i class="bi bi-x-lg"></i></button></td></tr>
      <?php endforeach; if (!$subjects): ?><tr><td colspan="6" class="text-muted text-center py-3">No subjects assigned yet.</td></tr><?php endif; ?>
      </tbody></table></div>
      <?php if (!$locked && $available): ?>
      <div class="panel-b border-top"><form method="post" class="row g-2 align-items-end"><?= csrf_field() ?><input type="hidden" name="action" value="add_subject">
        <div class="col-sm-6"><label class="form-label small mb-1">Assign subject</label><select name="subject_id" class="form-select form-select-sm" required>
          <option value="">Select</option><?php foreach ($available as $s): ?><option value="<?= $s['id'] ?>"><?= e($s['name']) ?> (<?= e($s['code']) ?>)</option><?php endforeach; ?></select></div>
        <div class="col-sm-3"><label class="form-label small mb-1">Max marks</label><input class="form-control form-control-sm" name="max_marks" value="100" required></div>
        <div class="col-sm-3"><button class="btn btn-green btn-sm w-100">Assign</button></div></form></div>
      <?php endif; ?>
    </div>
  </div>

  <div class="col-lg-5">
    <div class="panel"><div class="panel-h">Grading criteria</div><div class="panel-b">
      <p class="small text-muted">Applied to each subject (marks &divide; maximum) and to the overall percentage. Enter the Ministry's approved scale; a grade must start at 0%.</p>
      <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="scale">
        <table class="table table-sm align-middle"><thead><tr><th>Grade</th><th>From %</th><th>Description</th></tr></thead><tbody>
        <?php for ($i = 0; $i < 10; $i++): $r = $scale[$i] ?? ['grade' => '', 'min_percent' => '', 'description' => '']; ?>
          <tr><td><input class="form-control form-control-sm" style="width:64px" name="grade[]" maxlength="5" value="<?= e($r['grade']) ?>" <?= $dis ?>></td>
            <td><input class="form-control form-control-sm" style="width:84px" name="min[]" value="<?= $r['min_percent'] === '' ? '' : e(fmt_num($r['min_percent'])) ?>" <?= $dis ?>></td>
            <td><input class="form-control form-control-sm" name="desc[]" maxlength="60" value="<?= e($r['description']) ?>" <?= $dis ?>></td></tr>
        <?php endfor; ?></tbody></table>
        <button class="btn btn-navy btn-sm" <?= $dis ?>>Save grading scale</button>
      </form></div></div>
  </div>
</div>
<?php admin_footer();
