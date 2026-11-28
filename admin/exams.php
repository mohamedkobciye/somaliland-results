<?php
declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';
$u = require_perm('exams');

if (is_post()) {
    csrf_verify();
    $a = post_str('action', 20);
    if ($a === 'add_year') {
        $y = post_int('year');
        if ($y < 1990 || $y > 2100) { flash('err', 'Enter a valid year.'); }
        else {
            try { db_exec('INSERT INTO exam_years (year) VALUES (?)', [$y]); audit('exam_year_created', 'exam_year', $y); flash('ok', "Examination year $y created."); }
            catch (PDOException $ex) { flash('err', 'That year already exists.'); }
        }
    } elseif ($a === 'create_exam') {
        $yid = post_int('year_id'); $sess = post_str('session_name', 80); $type = post_str('exam_type', 120); $pass = (float)str_replace(',', '.', post_str('pass_percentage', 6));
        if (!db_val('SELECT id FROM exam_years WHERE id = ?', [$yid])) { flash('err', 'Select an examination year.'); }
        elseif ($sess === '' || $type === '') { flash('err', 'Session name and examination type are required.'); }
        elseif ($pass < 0 || $pass > 100) { flash('err', 'Pass percentage must be between 0 and 100.'); }
        else {
            try {
                db_exec('INSERT INTO exams (exam_year_id, session_name, exam_type, pass_percentage) VALUES (?,?,?,?)', [$yid, $sess, $type, $pass]);
                $eid = db_insert_id();
                copy_default_scale($eid);
                audit('exam_created', 'exam', $eid, "$sess / $type");
                flash('ok', 'Examination created. Now assign subjects and review the grading scale.');
                redirect('admin/exam_view.php?id=' . $eid);
            } catch (PDOException $ex) { flash('err', 'This year already has a session with that name.'); }
        }
    } elseif ($a === 'delete_exam') {
        $ex = get_exam(post_int('id'));
        if ($ex && !$ex['is_published'] && !db_val('SELECT COUNT(*) FROM registrations WHERE exam_id = ?', [$ex['id']])) {
            db_exec('DELETE FROM exams WHERE id = ?', [$ex['id']]); audit('exam_deleted', 'exam', $ex['id']); flash('ok', 'Examination deleted.');
        } else { flash('err', 'Only empty, unpublished examinations can be deleted.'); }
    }
    redirect('admin/exams.php');
}

$years = db_all('SELECT * FROM exam_years ORDER BY year DESC');
$exams = db_all('SELECT e.*, y.year, (SELECT COUNT(*) FROM registrations r WHERE r.exam_id = e.id) AS cands,
                        (SELECT COUNT(*) FROM exam_subjects es WHERE es.exam_id = e.id) AS subs
                   FROM exams e JOIN exam_years y ON y.id = e.exam_year_id ORDER BY y.year DESC, e.id DESC');
admin_header('Examinations');
?>
<div class="row g-3">
  <div class="col-lg-8">
    <div class="panel"><div class="panel-h">Examination sessions<a class="btn btn-sm btn-outline-primary" href="subjects.php"><i class="bi bi-book"></i> Subject catalogue</a></div>
      <div class="table-responsive"><table class="table table-hover align-middle mb-0">
        <thead><tr><th>Year</th><th>Session</th><th>Type</th><th class="text-end">Subjects</th><th class="text-end">Candidates</th><th>Pass mark</th><th>Status</th><th></th></tr></thead><tbody>
        <?php foreach ($exams as $x): ?>
          <tr><td class="fw-bold"><?= e($x['year']) ?></td><td><?= e($x['session_name']) ?></td><td class="small"><?= e($x['exam_type']) ?></td>
            <td class="text-end"><?= (int)$x['subs'] ?></td><td class="text-end"><?= number_format((int)$x['cands']) ?></td><td><?= e(fmt_num($x['pass_percentage'])) ?>%</td>
            <td><?= $x['is_published'] ? '<span class="badge text-bg-success">Published</span>' : '<span class="badge text-bg-warning">Unpublished</span>' ?></td>
            <td class="text-end text-nowrap"><a class="btn btn-sm btn-outline-primary" href="exam_view.php?id=<?= (int)$x['id'] ?>">Configure</a>
              <?php if (!$x['is_published'] && !$x['cands']): ?>
              <form method="post" class="d-inline"><?= csrf_field() ?><input type="hidden" name="action" value="delete_exam"><input type="hidden" name="id" value="<?= (int)$x['id'] ?>">
                <button class="btn btn-sm btn-outline-danger" data-confirm="Delete this examination?"><i class="bi bi-trash"></i></button></form><?php endif; ?></td></tr>
        <?php endforeach; if (!$exams): ?><tr><td colspan="8" class="text-center text-muted py-4">No examinations created yet.</td></tr><?php endif; ?>
        </tbody></table></div></div>
  </div>
  <div class="col-lg-4">
    <div class="panel mb-3"><div class="panel-h">New examination year</div><div class="panel-b">
      <form method="post" class="input-group"><?= csrf_field() ?><input type="hidden" name="action" value="add_year">
        <input type="number" class="form-control" name="year" placeholder="e.g. <?= date('Y') + 1 ?>" min="1990" max="2100" required><button class="btn btn-green">Add year</button></form>
      <div class="small text-muted mt-2">Existing: <?= e(implode(', ', array_column($years, 'year')) ?: 'none') ?></div>
    </div></div>
    <div class="panel"><div class="panel-h">New examination session</div><div class="panel-b">
      <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="create_exam">
        <div class="mb-2"><label class="form-label small mb-1">Year</label><select name="year_id" class="form-select form-select-sm" required>
          <option value="">Select</option><?php foreach ($years as $y): ?><option value="<?= $y['id'] ?>"><?= e($y['year']) ?></option><?php endforeach; ?></select></div>
        <div class="mb-2"><label class="form-label small mb-1">Session name</label><input class="form-control form-control-sm" name="session_name" value="Main Session" required maxlength="80"></div>
        <div class="mb-2"><label class="form-label small mb-1">Examination type</label><input class="form-control form-control-sm" name="exam_type" value="National Secondary School Certificate Examination" required maxlength="120"></div>
        <div class="mb-3"><label class="form-label small mb-1">Overall pass percentage</label><input class="form-control form-control-sm" name="pass_percentage" value="50" required></div>
        <button class="btn btn-navy btn-sm w-100">Create examination</button>
      </form></div></div>
  </div>
</div>
<?php admin_footer();
