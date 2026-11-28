<?php
declare(strict_types=1);
/** Shared HTML layout for the public portal and the admin area. */

function page_head(string $title, string $bodyClass = ''): void
{
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: private, no-store');
    ?><!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title><?= e($title) ?> | <?= e(cfg('app.name')) ?></title>
<link rel="icon" type="image/png" href="<?= e(asset('img/favicon.png')) ?>">
<link rel="stylesheet" href="<?= e(asset('vendor/bootstrap/css/bootstrap.min.css')) ?>">
<link rel="stylesheet" href="<?= e(asset('vendor/icons/bootstrap-icons.min.css')) ?>">
<link rel="stylesheet" href="<?= e(asset('css/app.css') . '?v=' . @filemtime(APP_ROOT . '/assets/css/app.css')) ?>">
</head>
<body class="<?= e($bodyClass) ?>">
<?php
}

function page_foot(): void
{
    ?>
<script src="<?= e(asset('vendor/bootstrap/js/bootstrap.bundle.min.js')) ?>"></script>
<script src="<?= e(asset('js/app.js') . '?v=' . @filemtime(APP_ROOT . '/assets/js/app.js')) ?>"></script>
</body>
</html>
<?php
}

// ------------------------------------------------------------ public layout
function public_header(string $title, string $active = ''): void
{
    page_head($title, 'public');
    $home = url('index.php');
    $links = [
        ['index.php#check', 'Check Results', 'search'],
        ['index.php#how', 'How it works', 'signpost-split'],
        ['index.php#regions', 'Regions', 'geo-alt'],
        ['index.php#grading', 'Grading', 'award'],
        ['index.php#faq', 'Help', 'question-circle'],
    ];
    $signedIn = isset($_SESSION['uid']);
    ?>
<div class="flag-bar no-print"><i></i><i></i><i></i></div>
<nav class="navbar navbar-expand-lg site-nav sticky-top no-print">
  <div class="container">
    <a class="navbar-brand site-brand" href="<?= e($home) ?>">
      <img src="<?= e(asset('img/logo.png')) ?>" alt="Somaliland emblem" width="52" height="52">
      <span><small>Jamhuuriyadda Somaliland</small><strong><?= e(cfg('app.ministry')) ?></strong></span>
    </a>
    <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#siteNav" aria-controls="siteNav" aria-expanded="false" aria-label="Menu">
      <i class="bi bi-list"></i>
    </button>
    <div class="collapse navbar-collapse" id="siteNav">
      <ul class="navbar-nav ms-auto align-items-lg-center gap-lg-1">
        <li class="nav-item"><a class="nav-link<?= $active === 'home' ? ' active' : '' ?>" href="<?= e($home) ?>"><i class="bi bi-house-door"></i> Home</a></li>
        <?php foreach ($links as [$href, $label, $icon]): ?>
          <li class="nav-item"><a class="nav-link" href="<?= e(url($href)) ?>"><i class="bi bi-<?= e($icon) ?>"></i> <?= e($label) ?></a></li>
        <?php endforeach; ?>
        <li class="nav-item ms-lg-2 mt-2 mt-lg-0">
          <?php if ($signedIn): ?>
            <a class="btn btn-login" href="<?= e(url('admin/index.php')) ?>"><i class="bi bi-speedometer2"></i> Dashboard</a>
          <?php else: ?>
            <a class="btn btn-login" href="<?= e(url('admin/login.php')) ?>"><i class="bi bi-box-arrow-in-right"></i> Staff Login</a>
          <?php endif; ?>
        </li>
      </ul>
    </div>
  </div>
</nav>
<?php
}

function public_footer(): void
{
    $regions = [];
    try { $regions = db_all('SELECT name FROM regions ORDER BY id'); } catch (Throwable $t) { $regions = []; }
    ?>
<footer class="site-footer no-print">
  <div class="container">
    <div class="row g-4">
      <div class="col-lg-4">
        <div class="d-flex align-items-center gap-3 mb-3">
          <img src="<?= e(asset('img/logo.png')) ?>" alt="" width="56" height="56">
          <div><div class="fw-bold text-white"><?= e(cfg('app.ministry')) ?></div><div class="small">Wasaaradda Waxbarashada iyo Sayniska</div></div>
        </div>
        <p class="small mb-3">The official portal for the national secondary school examination results of the Republic of Somaliland. Only results officially published by the Ministry are shown here.</p>
        <img src="<?= e(asset('img/flag.svg')) ?>" alt="Flag of Somaliland" class="footer-flag">
      </div>
      <div class="col-6 col-lg-2">
        <h6>Portal</h6>
        <ul class="list-unstyled small">
          <li><a href="<?= e(url('index.php#check')) ?>">Check results</a></li>
          <li><a href="<?= e(url('index.php#how')) ?>">How it works</a></li>
          <li><a href="<?= e(url('index.php#grading')) ?>">Grading scale</a></li>
          <li><a href="<?= e(url('index.php#faq')) ?>">Help &amp; FAQ</a></li>
          <li><a href="<?= e(url('admin/login.php')) ?>">Staff login</a></li>
        </ul>
      </div>
      <div class="col-6 col-lg-3">
        <h6>Regions</h6>
        <ul class="list-unstyled small footer-regions">
          <?php foreach ($regions as $r): ?><li><i class="bi bi-geo-alt"></i> <?= e($r['name']) ?></li><?php endforeach; ?>
        </ul>
      </div>
      <div class="col-lg-3">
        <h6>Contact</h6>
        <p class="small mb-1"><i class="bi bi-building"></i> <?= e(cfg('app.ministry')) ?></p>
        <p class="small mb-1"><i class="bi bi-geo-alt"></i> Hargeisa, <?= e(cfg('app.country')) ?></p>
        <p class="small mb-0"><i class="bi bi-info-circle"></i> For corrections to a result, contact your school or the Ministry's examinations office.</p>
      </div>
    </div>
    <div class="footer-bottom">
      <span>&copy; <?= date('Y') ?> <?= e(cfg('app.ministry')) ?>, <?= e(cfg('app.country')) ?>. All rights reserved.</span>
      <span>Waxbarashadu waa iftiin &mdash; Education is light.</span>
    </div>
  </div>
</footer>
<?php
    page_foot();
}

// ------------------------------------------------------------- admin layout
function admin_nav(): array
{
    return [
        ['label' => 'Overview', 'items' => [
            ['index.php', 'speedometer2', 'Dashboard', 'dashboard'],
        ]],
        ['label' => 'Students', 'items' => [
            ['students.php', 'people', 'Students', 'students'],
            ['import_students.php', 'upload', 'Import Students', 'students'],
        ]],
        ['label' => 'Examinations', 'items' => [
            ['exams.php', 'journal-bookmark', 'Exams & Subjects', 'exams'],
            ['marks.php', 'pencil-square', 'Enter Marks', 'marks'],
            ['import_marks.php', 'file-earmark-arrow-up', 'Import Marks', 'marks'],
            ['results.php', 'card-checklist', 'Results & Preview', 'marks'],
            ['publish.php', 'megaphone', 'Publish Results', 'publish'],
        ]],
        ['label' => 'Insights', 'items' => [
            ['reports.php', 'bar-chart-line', 'Reports & Analytics', 'reports'],
            ['audit.php', 'clock-history', 'Audit Trail', 'audit'],
        ]],
        ['label' => 'Administration', 'items' => [
            ['geography.php', 'geo-alt', 'Regions, Districts, Schools', 'geography'],
            ['users.php', 'person-gear', 'Users & Roles', 'users'],
            ['backups.php', 'database-check', 'Backups', 'backups'],
        ]],
    ];
}

function admin_header(string $title, string $active = ''): array
{
    $u = require_login();
    page_head($title, 'admin');
    $self = basename($_SERVER['SCRIPT_NAME']);
    ?>
<aside class="sidebar no-print">
  <a class="brand" href="<?= e(url('admin/index.php')) ?>">
    <img src="<?= e(asset('img/logo.png')) ?>" alt="">
    <span><?= e(cfg('app.name')) ?><small><?= e(cfg('app.ministry')) ?></small></span>
  </a>
  <button class="btn btn-sm btn-outline-light m-2 sidebar-toggle" type="button"><i class="bi bi-list"></i> Menu</button>
  <div class="nav-wrap pb-4">
  <?php foreach (admin_nav() as $group):
      $items = array_filter($group['items'], fn($i) => can($i[3]));
      if (!$items) { continue; } ?>
    <div class="nav-label"><?= e($group['label']) ?></div>
    <?php foreach ($items as [$href, $icon, $label]): ?>
      <a class="nav-link <?= $self === $href ? 'active' : '' ?>" href="<?= e(url('admin/' . $href)) ?>"><i class="bi bi-<?= e($icon) ?>"></i><?= e($label) ?></a>
    <?php endforeach; ?>
  <?php endforeach; ?>
  </div>
</aside>
<div class="main">
  <div class="topbar no-print">
    <div class="fw-bold text-navy fs-5"><?= e($title) ?></div>
    <div class="dropdown">
      <button class="btn btn-sm btn-light border dropdown-toggle" data-bs-toggle="dropdown" type="button">
        <i class="bi bi-person-circle"></i> <?= e($u['full_name']) ?> <span class="text-muted small">&middot; <?= e(role_label($u['role'])) ?></span>
      </button>
      <ul class="dropdown-menu dropdown-menu-end">
        <?php if ($u['region_name']): ?><li><span class="dropdown-item-text small text-muted">Region: <?= e($u['region_name']) ?></span></li><?php endif; ?>
        <?php if ($u['school_name']): ?><li><span class="dropdown-item-text small text-muted">School: <?= e($u['school_name']) ?></span></li><?php endif; ?>
        <li><a class="dropdown-item" href="<?= e(url('admin/profile.php')) ?>"><i class="bi bi-key"></i> Change password</a></li>
        <li><a class="dropdown-item" href="<?= e(url('index.php')) ?>" target="_blank"><i class="bi bi-box-arrow-up-right"></i> Public portal</a></li>
        <li><hr class="dropdown-divider"></li>
        <li>
          <form method="post" action="<?= e(url('admin/logout.php')) ?>"><?= csrf_field() ?>
            <button class="dropdown-item text-danger"><i class="bi bi-box-arrow-right"></i> Sign out</button></form>
        </li>
      </ul>
    </div>
  </div>
  <div class="content">
    <?= flash_render() ?>
<?php
    return $u;
}

function admin_footer(): void
{
    ?>
  </div>
</div>
<?php
    page_foot();
}

// ---------------------------------------------------------------- UI helpers
/** <option> list for exams. */
function exam_options(?int $selected, array $exams): string
{
    $o = '';
    foreach ($exams as $e) {
        $o .= '<option value="' . (int)$e['id'] . '"' . ((int)$e['id'] === (int)$selected ? ' selected' : '') . '>'
            . e(exam_label($e)) . ($e['is_published'] ? ' (published)' : ' (draft)') . '</option>';
    }
    return $o;
}

/** Cascading region/district/school filter controls respecting the user's scope. */
function geo_data(): array
{
    $u = current_user();
    $regions = db_all('SELECT id, name FROM regions ORDER BY name');
    $districts = db_all('SELECT id, region_id, name FROM districts ORDER BY name');
    [$w, $p] = scope_sql();
    $schools = db_all('SELECT sc.id, sc.name, sc.code, sc.district_id, d.region_id FROM schools sc JOIN districts d ON d.id = sc.district_id WHERE sc.is_active = 1' . $w . ' ORDER BY sc.name', $p);
    if ($u && $u['role'] === 'regional_officer') {
        $regions = array_values(array_filter($regions, fn($r) => (int)$r['id'] === (int)$u['region_id']));
        $districts = array_values(array_filter($districts, fn($r) => (int)$r['region_id'] === (int)$u['region_id']));
    } elseif ($u && $u['role'] === 'school_officer') {
        $sc = $schools[0] ?? null;
        $regions = $sc ? array_values(array_filter($regions, fn($r) => (int)$r['id'] === (int)$sc['region_id'])) : [];
        $districts = $sc ? array_values(array_filter($districts, fn($r) => (int)$r['id'] === (int)$sc['district_id'])) : [];
    }
    return [$regions, $districts, $schools];
}

function geo_selects(array $sel = [], bool $withSchool = true, string $colClass = 'col-md-3'): string
{
    [$regions, $districts, $schools] = geo_data();
    $h = '';
    $h .= '<div class="' . $colClass . '"><label class="form-label small mb-1">Region</label><select name="region_id" class="form-select form-select-sm" data-geo="region"><option value="">All regions</option>';
    foreach ($regions as $r) { $h .= '<option value="' . $r['id'] . '"' . ((int)($sel['region_id'] ?? 0) === (int)$r['id'] ? ' selected' : '') . '>' . e($r['name']) . '</option>'; }
    $h .= '</select></div>';
    $h .= '<div class="' . $colClass . '"><label class="form-label small mb-1">District</label><select name="district_id" class="form-select form-select-sm" data-geo="district"><option value="">All districts</option>';
    foreach ($districts as $d) { $h .= '<option value="' . $d['id'] . '" data-region="' . $d['region_id'] . '"' . ((int)($sel['district_id'] ?? 0) === (int)$d['id'] ? ' selected' : '') . '>' . e($d['name']) . '</option>'; }
    $h .= '</select></div>';
    if ($withSchool) {
        $h .= '<div class="' . $colClass . '"><label class="form-label small mb-1">School</label><select name="school_id" class="form-select form-select-sm" data-geo="school"><option value="">All schools</option>';
        foreach ($schools as $s) { $h .= '<option value="' . $s['id'] . '" data-district="' . $s['district_id'] . '" data-region="' . $s['region_id'] . '"' . ((int)($sel['school_id'] ?? 0) === (int)$s['id'] ? ' selected' : '') . '>' . e($s['name']) . ' (' . e($s['code']) . ')</option>'; }
        $h .= '</select></div>';
    }
    return $h;
}

/** Build a SQL filter (aliases sc, d) from region/district/school request values on top of the user's scope. */
function geo_filter_sql(array $src): array
{
    [$w, $p] = scope_sql();
    if (!empty($src['region_id']) && (int)$src['region_id'] > 0) { $w .= ' AND d.region_id = ?'; $p[] = (int)$src['region_id']; }
    if (!empty($src['district_id']) && (int)$src['district_id'] > 0) { $w .= ' AND d.id = ?'; $p[] = (int)$src['district_id']; }
    if (!empty($src['school_id']) && (int)$src['school_id'] > 0) { $w .= ' AND sc.id = ?'; $p[] = (int)$src['school_id']; }
    return [$w, $p];
}

function grade_pill(string $grade, ?string $lowGrade = null): string
{
    $low = in_array($grade, ['E', 'F', 'ABS', '-'], true);
    return '<span class="grade-pill' . ($low ? ' low' : '') . '">' . e($grade) . '</span>';
}
