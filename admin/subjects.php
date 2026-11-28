<?php
declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';
$u = require_perm('exams');

if (is_post()) {
    csrf_verify();
    $a = post_str('action', 12); $code = strtoupper(post_str('code', 20)); $name = post_str('name', 120);
    if ($a === 'add' || $a === 'edit') {
        if (!preg_match('/^[A-Z0-9_]{2,20}$/', $code) || $name === '') { flash('err', 'Code (2-20 letters/numbers) and name are required.'); }
        else {
            try {
                if ($a === 'add') { db_exec('INSERT INTO subjects (code, name) VALUES (?,?)', [$code, $name]); audit('subject_created', 'subject', $code, $name); }
                else { db_exec('UPDATE subjects SET code = ?, name = ? WHERE id = ?', [$code, $name, post_int('id')]); audit('subject_updated', 'subject', post_int('id'), "$code $name"); }
                flash('ok', 'Subject saved.');
            } catch (PDOException $ex) { flash('err', 'Subject code already exists.'); }
        }
    } elseif ($a === 'toggle') {
        db_exec('UPDATE subjects SET is_active = 1 - is_active WHERE id = ?', [post_int('id')]);
    }
    redirect('admin/subjects.php');
}
$subs = db_all('SELECT s.*, (SELECT COUNT(*) FROM exam_subjects es WHERE es.subject_id = s.id) AS used FROM subjects s ORDER BY s.name');
admin_header('Subject catalogue');
?>
<div class="row g-3"><div class="col-lg-8">
  <div class="panel"><div class="panel-h">Subjects <a class="btn btn-sm btn-outline-secondary" href="exams.php">&larr; Examinations</a></div>
    <div class="table-responsive"><table class="table align-middle mb-0"><thead><tr><th>Code</th><th>Name</th><th>Used in</th><th>Active</th><th></th></tr></thead><tbody>
    <?php foreach ($subs as $s): ?>
      <?php $f = 'f' . (int)$s['id']; ?>
      <tr>
        <td><form id="<?= $f ?>" method="post"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $s['id'] ?>"></form>
          <input form="<?= $f ?>" class="form-control form-control-sm" name="code" value="<?= e($s['code']) ?>" style="width:90px" maxlength="20"></td>
        <td><input form="<?= $f ?>" class="form-control form-control-sm" name="name" value="<?= e($s['name']) ?>" maxlength="120"></td>
        <td><?= (int)$s['used'] ?> exam(s)</td><td><?= $s['is_active'] ? '<span class="badge text-bg-success">Active</span>' : '<span class="badge text-bg-secondary">Inactive</span>' ?></td>
        <td class="text-nowrap"><button form="<?= $f ?>" class="btn btn-sm btn-outline-primary" name="action" value="edit">Save</button>
          <button form="<?= $f ?>" class="btn btn-sm btn-outline-secondary" name="action" value="toggle"><?= $s['is_active'] ? 'Deactivate' : 'Activate' ?></button></td></tr>
    <?php endforeach; ?></tbody></table></div></div>
</div><div class="col-lg-4">
  <div class="panel"><div class="panel-h">Add subject</div><div class="panel-b"><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="add">
    <div class="mb-2"><label class="form-label small">Code</label><input class="form-control" name="code" required maxlength="20" placeholder="e.g. AGR"></div>
    <div class="mb-3"><label class="form-label small">Name</label><input class="form-control" name="name" required maxlength="120"></div>
    <button class="btn btn-green w-100">Add subject</button></form></div></div>
</div></div>
<?php admin_footer();
