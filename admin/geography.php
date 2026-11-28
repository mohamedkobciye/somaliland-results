<?php
declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';
$u = require_perm('geography');
$tab = in_array($_GET['tab'] ?? '', ['regions', 'districts', 'schools'], true) ? $_GET['tab'] : 'regions';

function geo_try(callable $fn, string $okMsg, string $dupMsg = 'That name or code already exists.'): void
{
    try { $fn(); flash('ok', $okMsg); } catch (PDOException $ex) { flash('err', $ex->getCode() === '23000' ? $dupMsg : 'Could not save.'); error_log($ex->getMessage()); }
}

if (is_post()) {
    csrf_verify();
    $a = post_str('action', 20); $id = post_int('id'); $name = post_str('name', 200); $code = strtoupper(post_str('code', 20));
    if ($name === '' && $a !== 'toggle_school' && !str_starts_with($a, 'del_')) { flash('err', 'Name is required.'); redirect('admin/geography.php?tab=' . $tab); }
    switch ($a) {
        case 'add_region': geo_try(fn() => db_exec('INSERT INTO regions (code, name) VALUES (?,?)', [$code ?: strtoupper(substr($name, 0, 3)), $name]), 'Region added.'); audit('region_created', 'region', $name); break;
        case 'edit_region': geo_try(fn() => db_exec('UPDATE regions SET name = ?, code = ? WHERE id = ?', [$name, $code, $id]), 'Region updated.'); audit('region_updated', 'region', $id, $name); break;
        case 'del_region':
            if (db_val('SELECT COUNT(*) FROM districts WHERE region_id = ?', [$id])) { flash('err', 'Remove or move its districts first.'); }
            else { db_exec('DELETE FROM regions WHERE id = ?', [$id]); audit('region_deleted', 'region', $id); flash('ok', 'Region deleted.'); } break;
        case 'add_district': geo_try(fn() => db_exec('INSERT INTO districts (region_id, name) VALUES (?,?)', [post_int('region_id'), $name]), 'District added.'); audit('district_created', 'district', $name); break;
        case 'edit_district': geo_try(fn() => db_exec('UPDATE districts SET name = ?, region_id = ? WHERE id = ?', [$name, post_int('region_id'), $id]), 'District updated.'); audit('district_updated', 'district', $id, $name); break;
        case 'del_district':
            if (db_val('SELECT COUNT(*) FROM schools WHERE district_id = ?', [$id])) { flash('err', 'Remove or move its schools first.'); }
            else { db_exec('DELETE FROM districts WHERE id = ?', [$id]); audit('district_deleted', 'district', $id); flash('ok', 'District deleted.'); } break;
        case 'add_school':
            if (!preg_match('/^[A-Z0-9_\-]{2,20}$/', $code)) { flash('err', 'School code: 2-20 letters/numbers.'); break; }
            geo_try(fn() => db_exec('INSERT INTO schools (district_id, code, name) VALUES (?,?,?)', [post_int('district_id'), $code, $name]), 'School added.', 'School code already exists.'); audit('school_created', 'school', $code, $name); break;
        case 'edit_school':
            if (!preg_match('/^[A-Z0-9_\-]{2,20}$/', $code)) { flash('err', 'School code: 2-20 letters/numbers.'); break; }
            geo_try(fn() => db_exec('UPDATE schools SET name = ?, code = ?, district_id = ? WHERE id = ?', [$name, $code, post_int('district_id'), $id]), 'School updated.', 'School code already exists.'); audit('school_updated', 'school', $id, "$code $name"); break;
        case 'toggle_school': db_exec('UPDATE schools SET is_active = 1 - is_active WHERE id = ?', [$id]); audit('school_toggled', 'school', $id); break;
    }
    redirect('admin/geography.php?tab=' . $tab . (isset($_POST['page']) ? '&page=' . post_int('page') : ''));
}

$regions = db_all('SELECT r.*, (SELECT COUNT(*) FROM districts d WHERE d.region_id = r.id) AS dn FROM regions r ORDER BY r.name');
$districts = db_all('SELECT d.*, r.name AS region, (SELECT COUNT(*) FROM schools s WHERE s.district_id = d.id) AS sn FROM districts d JOIN regions r ON r.id = d.region_id ORDER BY r.name, d.name');
$sq = trim((string)($_GET['q'] ?? '')); $sp = []; $sw = '';
if ($sq !== '') { $like = '%' . addcslashes($sq, '%_\\') . '%'; $sw = ' AND (s.name LIKE ? OR s.code LIKE ?)'; $sp = [$like, $like]; }
$pg = paginate((int)db_val('SELECT COUNT(*) FROM schools s WHERE 1=1' . $sw, $sp), 20, get_int('page', 1));
$schools = $tab === 'schools' ? db_all('SELECT s.*, d.name AS district, r.name AS region, (SELECT COUNT(*) FROM students st WHERE st.school_id = s.id) AS stn
    FROM schools s JOIN districts d ON d.id = s.district_id JOIN regions r ON r.id = d.region_id WHERE 1=1' . $sw . ' ORDER BY s.name LIMIT ' . $pg['per'] . ' OFFSET ' . $pg['offset'], $sp) : [];
admin_header('Regions, districts & schools');
$tabs = ['regions' => 'Regions', 'districts' => 'Districts', 'schools' => 'Schools'];
?>
<ul class="nav nav-tabs mb-3"><?php foreach ($tabs as $k => $l): ?><li class="nav-item"><a class="nav-link <?= $tab === $k ? 'active' : '' ?>" href="?tab=<?= $k ?>"><?= $l ?></a></li><?php endforeach; ?></ul>

<?php if ($tab === 'regions'): ?>
<div class="panel"><div class="table-responsive"><table class="table align-middle mb-0"><thead><tr><th>Code</th><th>Region</th><th>Districts</th><th></th></tr></thead><tbody>
<?php foreach ($regions as $r): $f = 'r' . $r['id']; ?><tr>
  <td><form id="<?= $f ?>" method="post"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $r['id'] ?>"></form><input form="<?= $f ?>" name="code" class="form-control form-control-sm" style="width:80px" value="<?= e($r['code']) ?>"></td>
  <td><input form="<?= $f ?>" name="name" class="form-control form-control-sm" value="<?= e($r['name']) ?>"></td><td><?= (int)$r['dn'] ?></td>
  <td class="text-nowrap"><button form="<?= $f ?>" name="action" value="edit_region" class="btn btn-sm btn-outline-primary">Save</button>
    <button form="<?= $f ?>" name="action" value="del_region" class="btn btn-sm btn-outline-danger" data-confirm="Delete this region?"><i class="bi bi-trash"></i></button></td></tr><?php endforeach; ?>
<tr class="table-light"><td colspan="4"><form method="post" class="row g-2"><?= csrf_field() ?><input type="hidden" name="action" value="add_region">
  <div class="col-auto"><input name="code" class="form-control form-control-sm" placeholder="Code" style="width:80px" maxlength="10"></div>
  <div class="col"><input name="name" class="form-control form-control-sm" placeholder="New region name" required></div><div class="col-auto"><button class="btn btn-green btn-sm">Add region</button></div></form></td></tr>
</tbody></table></div></div>

<?php elseif ($tab === 'districts'): ?>
<div class="panel"><div class="table-responsive"><table class="table align-middle mb-0"><thead><tr><th>District</th><th>Region</th><th>Schools</th><th></th></tr></thead><tbody>
<?php foreach ($districts as $d): $f = 'd' . $d['id']; ?><tr>
  <td><form id="<?= $f ?>" method="post"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $d['id'] ?>"></form><input form="<?= $f ?>" name="name" class="form-control form-control-sm" value="<?= e($d['name']) ?>"></td>
  <td><select form="<?= $f ?>" name="region_id" class="form-select form-select-sm"><?php foreach ($regions as $r): ?><option value="<?= $r['id'] ?>" <?= $r['id'] == $d['region_id'] ? 'selected' : '' ?>><?= e($r['name']) ?></option><?php endforeach; ?></select></td>
  <td><?= (int)$d['sn'] ?></td><td class="text-nowrap"><button form="<?= $f ?>" name="action" value="edit_district" class="btn btn-sm btn-outline-primary">Save</button>
    <button form="<?= $f ?>" name="action" value="del_district" class="btn btn-sm btn-outline-danger" data-confirm="Delete this district?"><i class="bi bi-trash"></i></button></td></tr><?php endforeach; ?>
<tr class="table-light"><td colspan="4"><form method="post" class="row g-2"><?= csrf_field() ?><input type="hidden" name="action" value="add_district">
  <div class="col"><input name="name" class="form-control form-control-sm" placeholder="New district name" required></div>
  <div class="col"><select name="region_id" class="form-select form-select-sm" required><option value="">Region</option><?php foreach ($regions as $r): ?><option value="<?= $r['id'] ?>"><?= e($r['name']) ?></option><?php endforeach; ?></select></div>
  <div class="col-auto"><button class="btn btn-green btn-sm">Add district</button></div></form></td></tr>
</tbody></table></div></div>

<?php else: ?>
<div class="panel mb-3"><div class="panel-b"><form method="post" class="row g-2"><?= csrf_field() ?><input type="hidden" name="action" value="add_school">
  <div class="col-md-2"><input name="code" class="form-control form-control-sm" placeholder="Code (e.g. HGS004)" required maxlength="20"></div>
  <div class="col-md-4"><input name="name" class="form-control form-control-sm" placeholder="School name" required></div>
  <div class="col-md-4"><select name="district_id" class="form-select form-select-sm" required><option value="">District</option><?php foreach ($districts as $d): ?><option value="<?= $d['id'] ?>"><?= e($d['region']) ?> / <?= e($d['name']) ?></option><?php endforeach; ?></select></div>
  <div class="col-md-2"><button class="btn btn-green btn-sm w-100">Add school</button></div></form></div></div>
<form class="mb-2"><input type="hidden" name="tab" value="schools"><div class="input-group input-group-sm" style="max-width:360px"><input class="form-control" name="q" value="<?= e($sq) ?>" placeholder="Search schools"><button class="btn btn-navy">Search</button></div></form>
<div class="panel"><div class="table-responsive"><table class="table align-middle mb-0"><thead><tr><th>Code</th><th>School</th><th>District</th><th>Students</th><th></th></tr></thead><tbody>
<?php foreach ($schools as $s): $f = 's' . $s['id']; ?><tr class="<?= $s['is_active'] ? '' : 'table-secondary' ?>">
  <td><form id="<?= $f ?>" method="post"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $s['id'] ?>"><input type="hidden" name="page" value="<?= $pg['page'] ?>"></form><input form="<?= $f ?>" name="code" class="form-control form-control-sm" style="width:110px" value="<?= e($s['code']) ?>"></td>
  <td><input form="<?= $f ?>" name="name" class="form-control form-control-sm" value="<?= e($s['name']) ?>"></td>
  <td><select form="<?= $f ?>" name="district_id" class="form-select form-select-sm"><?php foreach ($districts as $d): ?><option value="<?= $d['id'] ?>" <?= $d['id'] == $s['district_id'] ? 'selected' : '' ?>><?= e($d['region']) ?> / <?= e($d['name']) ?></option><?php endforeach; ?></select></td>
  <td><?= (int)$s['stn'] ?></td><td class="text-nowrap"><button form="<?= $f ?>" name="action" value="edit_school" class="btn btn-sm btn-outline-primary">Save</button>
    <button form="<?= $f ?>" name="action" value="toggle_school" class="btn btn-sm btn-outline-secondary"><?= $s['is_active'] ? 'Deactivate' : 'Activate' ?></button></td></tr><?php endforeach; ?></tbody></table></div>
  <div class="panel-b pb-0 pager"><?= pager_html($pg) ?></div></div>
<?php endif; admin_footer();
