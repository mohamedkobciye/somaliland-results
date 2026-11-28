<?php
declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';
$u = require_perm('students');

$id = get_int('id');
$student = $id ? student_in_scope($id) : null;
if ($id && !$student) { not_found(); }

function add_registration(int $studentId, int $examId, string $roll, string &$err): bool
{
    $exam = get_exam($examId);
    if (!$exam) { $err = 'Select a valid examination.'; return false; }
    if ($exam['is_published']) { $err = 'This examination is published; unpublish it before changing registrations.'; return false; }
    if (!valid_roll($roll)) { $err = 'Roll number must be 3-20 characters: letters, numbers, / or -.'; return false; }
    try {
        db_exec('INSERT INTO registrations (exam_id, student_id, roll_number) VALUES (?,?,?)', [$examId, $studentId, $roll]);
        $rid = db_insert_id();
    } catch (PDOException $ex) {
        $err = $ex->getCode() === '23000' ? 'That roll number is already used in this examination, or the student is already registered for it.' : 'Could not save registration.';
        return false;
    }
    ensure_marks_rows($examId);
    recompute_results($examId, [$rid]);
    audit('registration_added', 'registration', $roll, "Student #$studentId registered for exam #$examId");
    return true;
}

if (is_post()) {
    csrf_verify();
    $action = post_str('action', 20);
    if ($action === 'save') {
        $name = preg_replace('/\s+/', ' ', post_str('full_name', 200));
        $gender = post_str('gender', 1);
        $dob = post_str('date_of_birth', 10);
        $schoolId = post_int('school_id');
        $err = null;
        if (mb_strlen($name) < 3) { $err = 'Enter the student\'s full name.'; }
        elseif (!in_array($gender, ['M', 'F'], true)) { $err = 'Select the sex of the student.'; }
        elseif ($dob !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $dob)) { $err = 'Invalid date of birth.'; }
        elseif (!$schoolId || !school_in_scope($schoolId)) { $err = 'Select a school you are authorised to manage.'; }
        if ($err) { flash('err', $err); }
        else {
            if ($student) {
                db_exec('UPDATE students SET full_name = ?, gender = ?, date_of_birth = ?, school_id = ? WHERE id = ?', [$name, $gender, $dob ?: null, $schoolId, $student['id']]);
                audit('student_updated', 'student', $student['id'], "Name: {$student['full_name']} -> $name; school {$student['school_id']} -> $schoolId");
                flash('ok', 'Student updated.');
                redirect('admin/student_edit.php?id=' . $student['id']);
            } else {
                db_exec('INSERT INTO students (full_name, gender, date_of_birth, school_id, created_by) VALUES (?,?,?,?,?)', [$name, $gender, $dob ?: null, $schoolId, $u['id']]);
                $sid = db_insert_id();
                audit('student_created', 'student', $sid, $name);
                $exam = post_int('exam_id'); $roll = normalize_roll(post_str('roll_number', 20));
                if ($exam && $roll !== '') {
                    $e2 = '';
                    if (!add_registration($sid, $exam, $roll, $e2)) { flash('warn', 'Student saved, but registration failed: ' . $e2); }
                }
                flash('ok', 'Student registered.');
                redirect('admin/student_edit.php?id=' . $sid);
            }
        }
    } elseif ($student && $action === 'add_reg') {
        $e2 = '';
        if (add_registration((int)$student['id'], post_int('exam_id'), normalize_roll(post_str('roll_number', 20)), $e2)) { flash('ok', 'Examination registration added.'); }
        else { flash('err', $e2); }
        redirect('admin/student_edit.php?id=' . $student['id']);
    } elseif ($student && $action === 'update_roll') {
        $reg = registration_in_scope(post_int('reg_id'));
        $roll = normalize_roll(post_str('roll_number', 20));
        $exam = $reg ? get_exam((int)$reg['exam_id']) : null;
        if (!$reg || (int)$reg['student_id'] !== (int)$student['id'] || !$exam) { forbidden(); }
        if ($exam['is_published']) { flash('err', 'This examination is published; unpublish it before changing roll numbers.'); }
        elseif (!valid_roll($roll)) { flash('err', 'Invalid roll number.'); }
        else {
            try {
                db_exec('UPDATE registrations SET roll_number = ? WHERE id = ?', [$roll, $reg['id']]);
                audit('roll_changed', 'registration', $reg['id'], "{$reg['roll_number']} -> $roll");
                flash('ok', 'Roll number updated.');
            } catch (PDOException $ex) { flash('err', 'That roll number is already used in this examination.'); }
        }
        redirect('admin/student_edit.php?id=' . $student['id']);
    } elseif ($student && $action === 'del_reg') {
        $reg = registration_in_scope(post_int('reg_id'));
        $exam = $reg ? get_exam((int)$reg['exam_id']) : null;
        if (!$reg || (int)$reg['student_id'] !== (int)$student['id'] || !$exam) { forbidden(); }
        $entered = (int)db_val("SELECT COUNT(*) FROM marks WHERE registration_id = ? AND entry_status <> 'pending'", [$reg['id']]);
        if ($exam['is_published']) { flash('err', 'Unpublish the examination first.'); }
        elseif ($entered > 0) { flash('err', 'Marks already exist for this registration, so it cannot be removed (audit history is kept).'); }
        else {
            db_exec('DELETE FROM registrations WHERE id = ?', [$reg['id']]);
            audit('registration_removed', 'registration', $reg['id'], $reg['roll_number']);
            flash('ok', 'Registration removed.');
        }
        redirect('admin/student_edit.php?id=' . $student['id']);
    }
}

$regs = $student ? db_all('SELECT r.id, r.roll_number, e.is_published, e.session_name, y.year, rs.status, rs.percentage, rs.grade
        FROM registrations r JOIN exams e ON e.id = r.exam_id JOIN exam_years y ON y.id = e.exam_year_id
        LEFT JOIN result_summaries rs ON rs.registration_id = r.id WHERE r.student_id = ? ORDER BY y.year DESC', [$student['id']]) : [];
$openExams = array_values(array_filter(exams_list(), fn($e) => !$e['is_published']));
[, , $schools] = geo_data();
$cur = $student ?: ['full_name' => '', 'gender' => '', 'date_of_birth' => '', 'school_id' => ''];
$cur = array_merge($cur, array_intersect_key($_POST, $cur));
admin_header($student ? 'Edit student' : 'Register student');
?>
<div class="row g-3">
  <div class="col-lg-6">
    <div class="panel"><div class="panel-h">Student details</div><div class="panel-b">
      <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="save">
        <div class="mb-3"><label class="form-label">Full name</label><input class="form-control" name="full_name" required maxlength="200" value="<?= e($cur['full_name']) ?>"></div>
        <div class="row g-3 mb-3">
          <div class="col-6"><label class="form-label">Sex</label><select name="gender" class="form-select" required>
            <option value="">Select</option><option value="M" <?= $cur['gender'] === 'M' ? 'selected' : '' ?>>Male</option><option value="F" <?= $cur['gender'] === 'F' ? 'selected' : '' ?>>Female</option></select></div>
          <div class="col-6"><label class="form-label">Date of birth (optional)</label><input type="date" class="form-control" name="date_of_birth" value="<?= e($cur['date_of_birth']) ?>"></div>
        </div>
        <div class="mb-3"><label class="form-label">School <span class="text-muted small">(determines district and region)</span></label>
          <select name="school_id" class="form-select" required><option value="">Select school</option>
          <?php foreach ($schools as $s): ?><option value="<?= $s['id'] ?>" <?= (int)$cur['school_id'] === (int)$s['id'] ? 'selected' : '' ?>><?= e($s['name']) ?> (<?= e($s['code']) ?>)</option><?php endforeach; ?></select></div>
        <?php if (!$student): ?>
        <hr><div class="small text-muted mb-2">Optionally register for an examination now</div>
        <div class="row g-3 mb-3">
          <div class="col-7"><select name="exam_id" class="form-select"><option value="">-- Examination --</option><?= exam_options(null, $openExams) ?></select></div>
          <div class="col-5"><input class="form-control" name="roll_number" placeholder="Roll number" maxlength="20"></div>
        </div>
        <?php endif; ?>
        <button class="btn btn-navy"><i class="bi bi-save"></i> Save student</button>
        <a class="btn btn-outline-secondary" href="students.php">Back</a>
      </form>
    </div></div>
  </div>

  <?php if ($student): ?>
  <div class="col-lg-6">
    <div class="panel"><div class="panel-h">Examination registrations</div><div class="panel-b">
      <?php foreach ($regs as $r): ?>
        <form method="post" class="border rounded p-2 mb-2"><?= csrf_field() ?><input type="hidden" name="reg_id" value="<?= (int)$r['id'] ?>">
          <div class="d-flex justify-content-between flex-wrap gap-1 mb-2">
            <strong><?= e($r['year']) ?> <span class="text-muted fw-normal"><?= e($r['session_name']) ?></span></strong>
            <span>
              <?= $r['is_published'] ? '<span class="badge text-bg-success">Published</span>' : '<span class="badge text-bg-warning">Unpublished</span>' ?>
              <?php if ($r['status']): ?><span class="badge text-bg-light border"><?= e($r['status']) ?> <?= $r['status'] !== 'INCOMPLETE' ? e(fmt_num($r['percentage'])) . '% ' . e($r['grade']) : '' ?></span><?php endif; ?>
            </span></div>
          <div class="input-group input-group-sm">
            <input class="form-control" name="roll_number" value="<?= e($r['roll_number']) ?>" maxlength="20" <?= $r['is_published'] ? 'readonly' : '' ?>>
            <?php if (!$r['is_published']): ?>
            <button class="btn btn-outline-primary" name="action" value="update_roll">Update roll</button>
            <button class="btn btn-outline-danger" name="action" value="del_reg" data-confirm="Remove this registration?">Remove</button>
            <?php endif; ?>
            <a class="btn btn-outline-secondary" href="results.php?view=<?= (int)$r['id'] ?>">View</a>
          </div>
        </form>
      <?php endforeach; if (!$regs): ?><p class="text-muted">Not registered for any examination yet.</p><?php endif; ?>
      <?php if ($openExams): ?>
      <hr><form method="post" class="row g-2"><?= csrf_field() ?><input type="hidden" name="action" value="add_reg">
        <div class="col-12 small fw-semibold">Add registration</div>
        <div class="col-7"><select name="exam_id" class="form-select form-select-sm" required><option value="">-- Examination --</option><?= exam_options(null, $openExams) ?></select></div>
        <div class="col-5"><input class="form-control form-control-sm" name="roll_number" placeholder="Roll number" required maxlength="20"></div>
        <div class="col-12"><button class="btn btn-green btn-sm"><i class="bi bi-plus-lg"></i> Register for exam</button></div>
      </form>
      <?php endif; ?>
    </div></div>
  </div>
  <?php endif; ?>
</div>
<?php admin_footer();
