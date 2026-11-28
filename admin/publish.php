<?php
declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';
$u = require_perm('publish');

$examId = is_post() ? post_int('exam_id') : get_int('exam_id');
$exam = $examId ? get_exam($examId) : null;

if (is_post() && $exam) {
    csrf_verify();
    $a = post_str('action', 12);
    if ($a === 'publish' && !$exam['is_published']) {
        recompute_results($examId);
        $st = db_one("SELECT COUNT(*) AS n, SUM(rs.status = 'INCOMPLETE' OR rs.status IS NULL) AS inc FROM registrations r LEFT JOIN result_summaries rs ON rs.registration_id = r.id WHERE r.exam_id = ?", [$examId]);
        if ((int)$st['n'] === 0) { flash('err', 'There are no candidates in this examination.'); }
        elseif (!(int)db_val('SELECT COUNT(*) FROM exam_subjects WHERE exam_id = ?', [$examId])) { flash('err', 'No subjects are assigned to this examination.'); }
        elseif ((int)$st['inc'] > 0 && !isset($_POST['accept_incomplete'])) { flash('err', $st['inc'] . ' candidate(s) have incomplete marks. Tick the confirmation box to publish anyway.'); }
        elseif (post_str('confirm', 20) !== 'PUBLISH') { flash('err', 'Type PUBLISH to confirm.'); }
        else {
            db_exec('UPDATE exams SET is_published = 1, published_at = NOW(), published_by = ? WHERE id = ?', [$u['id'], $examId]);
            audit('results_published', 'exam', $examId, exam_label($exam) . '; incomplete: ' . (int)$st['inc']);
            flash('ok', 'Results for ' . exam_label($exam) . ' are now live on the public portal.');
        }
    } elseif ($a === 'unpublish' && $exam['is_published']) {
        $reason = post_str('reason', 255);
        if ($reason === '') { flash('err', 'A reason is required to unpublish results.'); }
        else {
            db_exec('UPDATE exams SET is_published = 0, published_at = NULL WHERE id = ?', [$examId]);
            audit('results_unpublished', 'exam', $examId, exam_label($exam) . '; reason: ' . $reason);
            flash('ok', 'Results have been withdrawn from the public portal.');
        }
    }
    redirect('admin/publish.php?exam_id=' . $examId);
}

$exams = exams_list(); $st = null; $byRegion = [];
if ($exam) {
    $st = db_one("SELECT COUNT(r.id) AS n, SUM(rs.status='PASS') AS pass, SUM(rs.status='FAIL') AS fail,
                         SUM(r.id IS NOT NULL AND (rs.status='INCOMPLETE' OR rs.status IS NULL)) AS inc,
                         AVG(CASE WHEN rs.status <> 'INCOMPLETE' THEN rs.percentage END) AS avgp
                    FROM registrations r LEFT JOIN result_summaries rs ON rs.registration_id = r.id WHERE r.exam_id = ?", [$examId]);
    $byRegion = db_all("SELECT rg.name, COUNT(*) AS n, SUM(rs.status='PASS') AS pass, SUM(rs.status='FAIL') AS fail
                          FROM registrations r JOIN students s ON s.id = r.student_id JOIN schools sc ON sc.id = s.school_id JOIN districts d ON d.id = sc.district_id JOIN regions rg ON rg.id = d.region_id
                          LEFT JOIN result_summaries rs ON rs.registration_id = r.id WHERE r.exam_id = ? GROUP BY rg.id ORDER BY rg.name", [$examId]);
}
admin_header('Publish results', 'publish');
?>
<div class="panel mb-3"><div class="panel-b"><form method="get" class="row g-2 align-items-end">
  <div class="col-md-5"><label class="form-label small mb-1">Examination</label><select name="exam_id" class="form-select" required><option value="">Select examination</option><?= exam_options($examId, $exams) ?></select></div>
  <div class="col-auto"><button class="btn btn-navy">Open</button></div></form></div></div>

<?php if ($exam): $done = (int)$st['pass'] + (int)$st['fail']; ?>
<div class="row g-3">
  <div class="col-lg-7">
    <div class="panel"><div class="panel-h">Pre-publication summary: <?= e(exam_label($exam)) ?>
      <?= $exam['is_published'] ? '<span class="badge text-bg-success">LIVE since ' . e(fmt_dt($exam['published_at'])) . '</span>' : '<span class="badge text-bg-warning">Not published</span>' ?></div>
      <div class="panel-b">
        <div class="row g-3 text-center mb-3">
          <?php foreach ([['Candidates', $st['n']], ['Passed', $st['pass']], ['Failed', $st['fail']], ['Incomplete', $st['inc']]] as [$l, $n]): ?>
            <div class="col-6 col-md-3"><div class="fs-3 fw-bold text-navy"><?= number_format((int)$n) ?></div><div class="small text-muted"><?= $l ?></div></div><?php endforeach; ?></div>
        <div class="small mb-1">Pass rate (complete results): <strong><?= $done ? fmt_num(100 * $st['pass'] / $done, 1) . '%' : '-' ?></strong> &middot; Average: <strong><?= $st['avgp'] !== null ? fmt_num($st['avgp'], 1) . '%' : '-' ?></strong> &middot; Pass mark <?= e(fmt_num($exam['pass_percentage'])) ?>%</div>
        <div class="bar mb-3"><i style="width:<?= $done ? round(100 * $st['pass'] / $done) : 0 ?>%"></i></div>
        <table class="table table-sm"><thead><tr><th>Region</th><th class="text-end">Candidates</th><th class="text-end">Pass</th><th class="text-end">Fail</th></tr></thead><tbody>
          <?php foreach ($byRegion as $r): ?><tr><td><?= e($r['name']) ?></td><td class="text-end"><?= number_format((int)$r['n']) ?></td><td class="text-end"><?= (int)$r['pass'] ?></td><td class="text-end"><?= (int)$r['fail'] ?></td></tr><?php endforeach; ?></tbody></table>
        <a class="btn btn-outline-primary btn-sm" href="results.php?exam_id=<?= $examId ?>"><i class="bi bi-eye"></i> Preview individual results</a>
        <a class="btn btn-outline-primary btn-sm" href="reports.php?type=school&amp;exam_id=<?= $examId ?>"><i class="bi bi-bar-chart"></i> School report</a>
      </div></div>
  </div>
  <div class="col-lg-5">
    <?php if (!$exam['is_published']): ?>
    <div class="panel border-success"><div class="panel-h text-success">Publish to the public portal</div><div class="panel-b">
      <p class="small text-muted">After publishing, students can see their results with their roll number. Marks are locked until the exam is unpublished.</p>
      <form method="post"><?= csrf_field() ?><input type="hidden" name="exam_id" value="<?= $examId ?>"><input type="hidden" name="action" value="publish">
        <?php if ((int)$st['inc'] > 0): ?><div class="alert alert-warning py-2 small"><?= (int)$st['inc'] ?> candidate(s) have incomplete marks. They will see a "not complete" notice.
          <div class="form-check mt-1"><input class="form-check-input" type="checkbox" name="accept_incomplete" id="ai"><label class="form-check-label" for="ai">Publish anyway</label></div></div><?php endif; ?>
        <label class="form-label small">Type <strong>PUBLISH</strong> to confirm</label>
        <input class="form-control mb-3" name="confirm" autocomplete="off" required>
        <button class="btn btn-green w-100"><i class="bi bi-megaphone"></i> Publish results</button></form>
    </div></div>
    <?php else: ?>
    <div class="panel border-danger"><div class="panel-h text-danger">Unpublish (withdraw) results</div><div class="panel-b">
      <p class="small text-muted">Use only when an error must be corrected. Results disappear from the public portal immediately.</p>
      <form method="post" data-confirm="Withdraw these results from the public portal?"><?= csrf_field() ?><input type="hidden" name="exam_id" value="<?= $examId ?>"><input type="hidden" name="action" value="unpublish">
        <label class="form-label small">Reason (recorded in the audit trail)</label><input class="form-control mb-3" name="reason" required maxlength="255">
        <button class="btn btn-danger w-100"><i class="bi bi-eye-slash"></i> Unpublish results</button></form>
    </div></div>
    <?php endif; ?>
  </div>
</div>
<?php endif; admin_footer();
