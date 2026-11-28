<?php
declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';
$u = require_perm('marks');

const MARK_FILTER_KEYS = ['exam_id', 'q', 'region_id', 'district_id', 'school_id', 'incomplete', 'page'];
function marks_qs(array $src): string
{
    return http_build_query(array_filter(array_intersect_key($src, array_flip(MARK_FILTER_KEYS)), fn($v) => $v !== '' && $v !== null));
}

$examId = is_post() ? post_int('exam_id') : get_int('exam_id');
$exam = $examId ? get_exam($examId) : null;
$exams = exams_list();

if (is_post() && $exam) {
    csrf_verify();
    if ($exam['is_published']) { flash('err', 'This examination is published. Unpublish it before editing marks.'); redirect('admin/marks.php?' . marks_qs($_GET + ['exam_id' => $examId])); }
    $posted = $_POST['m'] ?? [];
    $reason = post_str('reason', 255) ?: null;
    $regIds = array_values(array_filter(array_map('intval', array_keys(is_array($posted) ? $posted : [])), fn($x) => $x > 0));
    $valid = [];
    if ($regIds) {
        [$w, $p] = scope_sql();
        $in = implode(',', $regIds);
        foreach (db_all("SELECT r.id FROM registrations r JOIN students s ON s.id = r.student_id JOIN schools sc ON sc.id = s.school_id JOIN districts d ON d.id = sc.district_id
                          WHERE r.exam_id = ? AND r.id IN ($in)" . $w, array_merge([$examId], $p)) as $r) { $valid[(int)$r['id']] = true; }
    }
    $esIds = array_map('intval', array_column(db_all('SELECT id FROM exam_subjects WHERE exam_id = ?', [$examId]), 'id'));
    $changed = 0; $touched = []; $errors = [];
    $pdo = db(); $pdo->beginTransaction();
    try {
        foreach ($posted as $rid => $cells) {
            $rid = (int)$rid;
            if (!isset($valid[$rid]) || !is_array($cells)) { continue; }
            foreach ($cells as $esid => $raw) {
                $esid = (int)$esid;
                if (!in_array($esid, $esIds, true) || !is_string($raw)) { continue; }
                [$did, $err] = marks_apply($rid, $esid, $raw, 'manual', $reason);
                if ($err) { $errors[] = db_val('SELECT roll_number FROM registrations WHERE id = ?', [$rid]) . ': ' . $err; }
                if ($did) { $changed++; $touched[$rid] = true; }
            }
        }
        $pdo->commit();
    } catch (Throwable $ex) { $pdo->rollBack(); error_log($ex->getMessage()); flash('err', 'Saving failed; no changes were made.'); redirect('admin/marks.php?' . marks_qs($_GET + ['exam_id' => $examId])); }
    if ($touched) { recompute_results($examId, array_keys($touched)); audit('marks_saved', 'exam', $examId, "$changed mark(s) changed" . ($reason ? "; reason: $reason" : '')); }
    flash($errors ? 'warn' : 'ok', "$changed mark(s) saved." . ($errors ? ' Not saved: ' . implode('; ', array_slice($errors, 0, 8)) : ''));
    parse_str((string)($_POST['qs'] ?? ''), $back);
    redirect('admin/marks.php?' . marks_qs($back + ['exam_id' => $examId]));
}

$subjects = []; $rows = []; $marks = []; $pg = null; $q = trim((string)($_GET['q'] ?? ''));
if ($exam) {
    $subjects = db_all('SELECT es.id, es.max_marks, sub.code, sub.name FROM exam_subjects es JOIN subjects sub ON sub.id = es.subject_id WHERE es.exam_id = ? ORDER BY es.sort_order, sub.name', [$examId]);
    [$w, $p] = geo_filter_sql($_GET);
    $params = array_merge([$examId], $p);
    if ($q !== '') {
        $like = '%' . addcslashes($q, '%_\\') . '%';
        $w .= ' AND (s.full_name LIKE ? OR r.roll_number LIKE ?)'; $params[] = $like; $params[] = $like;
    }
    if (!empty($_GET['incomplete'])) { $w .= " AND (rs.status IS NULL OR rs.status = 'INCOMPLETE')"; }
    $from = ' FROM registrations r JOIN students s ON s.id = r.student_id JOIN schools sc ON sc.id = s.school_id JOIN districts d ON d.id = sc.district_id
              LEFT JOIN result_summaries rs ON rs.registration_id = r.id WHERE r.exam_id = ?' . $w;
    $pg = paginate((int)db_val('SELECT COUNT(*)' . $from, $params), 25, get_int('page', 1));
    $rows = db_all('SELECT r.id, r.roll_number, s.full_name, sc.name AS school, rs.percentage, rs.grade, rs.status' . $from . ' ORDER BY r.roll_number LIMIT ' . $pg['per'] . ' OFFSET ' . $pg['offset'], $params);
    if ($rows) {
        $in = implode(',', array_map('intval', array_column($rows, 'id')));
        foreach (db_all("SELECT registration_id, exam_subject_id, marks_obtained, entry_status FROM marks WHERE registration_id IN ($in)") as $m) {
            $marks[$m['registration_id']][$m['exam_subject_id']] = mark_display($m['entry_status'], $m['marks_obtained']);
        }
    }
}
admin_header('Enter marks', 'marks');
?>
<div class="panel mb-3"><div class="panel-b">
  <form method="get" class="row g-2 align-items-end" data-geo-root>
    <div class="col-md-3"><label class="form-label small mb-1">Examination</label>
      <select name="exam_id" class="form-select form-select-sm" required><option value="">Select examination</option><?= exam_options($examId, $exams) ?></select></div>
    <div class="col-md-3"><label class="form-label small mb-1">Roll number / name</label><input class="form-control form-control-sm" name="q" value="<?= e($q) ?>"></div>
    <?= geo_selects($_GET, true, 'col-md-2') ?>
    <div class="col-md-12 d-flex flex-wrap gap-3 align-items-center">
      <div class="form-check"><input class="form-check-input" type="checkbox" id="inc" name="incomplete" value="1" <?= !empty($_GET['incomplete']) ? 'checked' : '' ?>><label class="form-check-label small" for="inc">Only candidates with pending marks</label></div>
      <button class="btn btn-navy btn-sm"><i class="bi bi-funnel"></i> Load</button>
      <?php if ($exam): ?>
        <a class="btn btn-outline-primary btn-sm ms-auto" href="import_marks.php?exam_id=<?= $examId ?>"><i class="bi bi-file-earmark-arrow-up"></i> Import from Excel/CSV</a>
        <a class="btn btn-outline-secondary btn-sm" href="template.php?<?= e(http_build_query(['type' => 'marks', 'format' => 'xlsx'] + array_intersect_key($_GET, array_flip(['exam_id', 'region_id', 'district_id', 'school_id'])))) ?>"><i class="bi bi-download"></i> Marks sheet</a>
      <?php endif; ?>
    </div>
  </form>
</div></div>

<?php if ($exam): ?>
  <?php if ($exam['is_published']): ?><div class="alert alert-warning"><i class="bi bi-lock"></i> This examination is <strong>published</strong>; marks are read-only. A Ministry administrator can unpublish it to allow corrections.</div><?php endif; ?>
  <?php if (!$subjects): ?><div class="alert alert-info">No subjects are assigned to this examination yet.</div><?php else: ?>
  <form method="post"><?= csrf_field() ?><input type="hidden" name="exam_id" value="<?= $examId ?>"><input type="hidden" name="qs" value="<?= e(marks_qs($_GET)) ?>">
  <div class="panel">
    <div class="panel-h"><span><?= e(exam_label($exam)) ?> &middot; <?= number_format($pg['total']) ?> candidate(s)</span>
      <span class="small text-muted fw-normal">Type a mark, <b>A</b> = absent, <b>-</b> = subject not taken, blank = pending. Enter moves down.</span></div>
    <div class="table-responsive"><table class="table table-sm table-hover marks-grid mb-0">
      <thead><tr><th>Roll no.</th><th>Student</th><?php foreach ($subjects as $s): ?><th class="text-center" title="<?= e($s['name']) ?>"><?= e($s['code']) ?><br><small class="fw-normal text-muted">/<?= e(fmt_num($s['max_marks'])) ?></small></th><?php endforeach; ?><th class="text-center">%</th><th>Grade</th><th>Status</th></tr></thead>
      <tbody>
      <?php foreach ($rows as $ri => $r): ?>
        <tr><td class="fw-semibold text-nowrap"><?= e($r['roll_number']) ?></td><td class="text-nowrap"><?= e($r['full_name']) ?><br><small class="text-muted"><?= e($r['school']) ?></small></td>
          <?php foreach ($subjects as $ci => $s): $val = $marks[$r['id']][$s['id']] ?? ''; ?>
            <td class="text-center"><input type="text" class="form-control form-control-sm" name="m[<?= (int)$r['id'] ?>][<?= (int)$s['id'] ?>]" value="<?= e($val) ?>"
                 data-row="<?= $ri ?>" data-col="<?= $ci ?>" autocomplete="off" maxlength="8" <?= $exam['is_published'] ? 'readonly' : '' ?>></td>
          <?php endforeach; ?>
          <td class="text-center"><?= $r['status'] && $r['status'] !== 'INCOMPLETE' ? e(fmt_num($r['percentage'])) : '-' ?></td>
          <td><?= $r['status'] && $r['status'] !== 'INCOMPLETE' ? grade_pill($r['grade']) : '' ?></td>
          <td><?= match ($r['status']) { 'PASS' => '<span class="badge text-bg-success">PASS</span>', 'FAIL' => '<span class="badge text-bg-danger">FAIL</span>', default => '<span class="badge text-bg-secondary">Pending</span>' } ?></td></tr>
      <?php endforeach; if (!$rows): ?><tr><td colspan="<?= count($subjects) + 5 ?>" class="text-center text-muted py-4">No candidates match.</td></tr><?php endif; ?>
      </tbody></table></div>
    <?php if ($rows && !$exam['is_published']): ?>
    <div class="panel-b border-top d-flex flex-wrap gap-2 align-items-center">
      <input class="form-control form-control-sm" style="max-width:340px" name="reason" maxlength="255" placeholder="Reason for correction (recorded in audit trail, optional)">
      <button class="btn btn-green"><i class="bi bi-save"></i> Save marks on this page</button>
      <span class="ms-auto pager"><?= pager_html($pg) ?></span>
    </div>
    <?php else: ?><div class="panel-b pb-0 pager"><?= pager_html($pg) ?></div><?php endif; ?>
  </div></form>
  <?php endif; ?>
<?php endif; admin_footer();
