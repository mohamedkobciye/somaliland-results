<?php
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';

$error = null;
$choices = [];
$years = db_all('SELECT DISTINCT y.year FROM exam_years y JOIN exams e ON e.exam_year_id = y.id WHERE e.is_published = 1 ORDER BY y.year DESC');
$yearList = array_map(fn($r) => (int)$r['year'], $years);
$roll = '';
$selYear = $yearList[0] ?? 0;

if (is_post()) {
    csrf_verify();
    $ip = client_ip();
    $roll = normalize_roll(post_str('roll_number', 30));
    $selYear = post_int('exam_year');
    $maxAttempts = (int)cfg('security.lookup_max_attempts');
    $maxFails = (int)cfg('security.lookup_max_failures');

    if (rl_count('lookup_fail', $ip, 900) >= $maxFails || rl_count('lookup', $ip, 600) >= $maxAttempts) {
        $wait = max(rl_retry_after('lookup_fail', $ip, 900), rl_retry_after('lookup', $ip, 600));
        $error = 'Too many attempts. Please wait ' . max(1, (int)ceil($wait / 60)) . ' minute(s) before trying again.';
    } elseif (!valid_roll($roll) || !in_array($selYear, $yearList, true)) {
        rl_hit('lookup', $ip, 600);
        $error = 'Enter a valid examination roll number and select the examination year.';
    } else {
        rl_hit('lookup', $ip, 600);
        $hits = db_all(
            'SELECT r.id, e.session_name FROM registrations r
               JOIN exams e ON e.id = r.exam_id JOIN exam_years y ON y.id = e.exam_year_id
              WHERE r.roll_number = ? AND y.year = ? AND e.is_published = 1 ORDER BY e.id LIMIT 5',
            [$roll, $selYear]
        );
        if (!$hits) {
            rl_hit('lookup_fail', $ip, 900);
            $error = 'No published result was found for this roll number and year. Check the number and try again.';
        } else {
            $views = $_SESSION['views'] ?? [];
            $tokens = [];
            foreach ($hits as $h) {
                $t = bin2hex(random_bytes(16));
                $views[$t] = (int)$h['id'];
                $tokens[] = [$t, $h['session_name']];
            }
            $_SESSION['views'] = array_slice($views, -10, null, true);   // keep the last 10 only
            if (count($tokens) === 1) { redirect('result.php?t=' . $tokens[0][0]); }
            $choices = $tokens;
        }
    }
}

// ---- homepage figures (only published data is counted)
$stats = ['schools' => 0, 'candidates' => 0, 'passrate' => null, 'years' => count($yearList)];
try {
    $stats['schools'] = (int)db_val('SELECT COUNT(*) FROM schools WHERE is_active = 1');
    $stats['candidates'] = (int)db_val('SELECT COUNT(*) FROM registrations r JOIN exams e ON e.id = r.exam_id WHERE e.is_published = 1');
    $pr = db_val("SELECT AVG(rs.status = 'PASS') * 100 FROM result_summaries rs JOIN registrations r ON r.id = rs.registration_id
                  JOIN exams e ON e.id = r.exam_id WHERE e.is_published = 1 AND rs.status <> 'INCOMPLETE'");
    $stats['passrate'] = $pr === null ? null : (float)$pr;
} catch (Throwable $t) { /* figures are optional */ }
$regions = db_all('SELECT g.id, g.code, g.name, COUNT(DISTINCT d.id) AS districts, COUNT(DISTINCT s.id) AS schools
                     FROM regions g LEFT JOIN districts d ON d.region_id = g.id LEFT JOIN schools s ON s.district_id = d.id AND s.is_active = 1
                    GROUP BY g.id, g.code, g.name ORDER BY g.id');
$capitals = ['MJ' => 'Hargeisa', 'AW' => 'Borama', 'SH' => 'Berbera', 'TG' => 'Burao', 'SN' => 'Erigavo', 'SL' => 'Las Anod'];
$grades = db_all('SELECT grade, min_percent, description FROM grade_scales WHERE exam_id IS NULL ORDER BY min_percent DESC');
$fmtInt = fn(int $n) => $n > 0 ? number_format($n) : '&mdash;';

public_header('Check Your Results', 'home');
?>
<section class="home-hero" id="check">
  <div class="container position-relative">
    <div class="row align-items-center g-5">
      <div class="col-lg-6 text-white">
        <span class="hero-eyebrow"><img src="<?= e(asset('img/flag.svg')) ?>" alt="" width="30" height="15"> Jamhuuriyadda Somaliland</span>
        <h1 class="hero-title">National Examination<br><span>Results Portal</span></h1>
        <p class="hero-somali">Hubi natiijada imtixaanka qaranka ee dugsiyada sare.</p>
        <p class="hero-lead">Students across all regions of Somaliland can check their official secondary school certificate examination results here &mdash; quickly, securely and free of charge.</p>
        <div class="hero-points">
          <span><i class="bi bi-shield-check"></i> Official results</span>
          <span><i class="bi bi-lightning-charge"></i> Instant access</span>
          <span><i class="bi bi-printer"></i> Printable slip</span>
        </div>
      </div>
      <div class="col-lg-6">
        <div class="result-box">
          <div class="result-box-head">
            <img src="<?= e(asset('img/logo.png')) ?>" alt="" width="54" height="54">
            <div><h2>Check your result</h2><p>Hubi natiijadaada</p></div>
          </div>
          <?php if ($error): ?><div class="alert alert-danger"><i class="bi bi-exclamation-triangle"></i> <?= e($error) ?></div><?php endif; ?>

          <?php if ($choices): ?>
            <h5 class="text-navy">Select the examination session</h5>
            <p class="text-muted small">More than one published session matches this roll number and year.</p>
            <div class="list-group">
              <?php foreach ($choices as [$t, $name]): ?>
                <a class="list-group-item list-group-item-action" href="<?= e(url('result.php?t=' . $t)) ?>"><?= e($name) ?></a>
              <?php endforeach; ?>
            </div>
          <?php elseif (!$yearList): ?>
            <div class="empty-state">
              <i class="bi bi-hourglass-split"></i>
              <h5>Results are not published yet</h5>
              <p class="mb-0">Natiijooyinka weli lama soo saarin. The Ministry will announce when this year's results are available. Please check back later.</p>
            </div>
          <?php else: ?>
          <form method="post" autocomplete="off" novalidate>
            <?= csrf_field() ?>
            <label for="roll" class="form-label fw-semibold">Roll number <span class="text-muted fw-normal">/ Lambarka imtixaanka</span></label>
            <div class="input-group input-group-lg mb-3">
              <span class="input-group-text"><i class="bi bi-person-badge"></i></span>
              <input type="text" class="form-control" id="roll" name="roll_number" maxlength="20" required placeholder="e.g. 2025-00001" value="<?= e($roll) ?>" autofocus>
            </div>
            <label for="year" class="form-label fw-semibold">Examination year <span class="text-muted fw-normal">/ Sannadka</span></label>
            <div class="input-group input-group-lg mb-4">
              <span class="input-group-text"><i class="bi bi-calendar3"></i></span>
              <select class="form-select" id="year" name="exam_year" required>
                <?php foreach ($yearList as $y): ?><option value="<?= $y ?>" <?= $y === $selYear ? 'selected' : '' ?>><?= $y ?></option><?php endforeach; ?>
              </select>
            </div>
            <button class="btn btn-check-result btn-lg w-100" type="submit"><i class="bi bi-search"></i> Check Result</button>
            <p class="small text-muted text-center mt-3 mb-0"><i class="bi bi-lock"></i> Your result is shown only to you, in this browser.</p>
          </form>
          <?php endif; ?>
        </div>
      </div>
    </div>
  </div>
  <img class="hero-landscape" src="<?= e(asset('img/hero-landscape.svg')) ?>" alt="">
</section>

<section class="stats-strip">
  <div class="container">
    <div class="row g-3">
      <div class="col-6 col-md-3"><div class="stat"><i class="bi bi-map"></i><b><?= count($regions) ?></b><span>Regions</span></div></div>
      <div class="col-6 col-md-3"><div class="stat"><i class="bi bi-building"></i><b><?= $fmtInt($stats['schools']) ?></b><span>Secondary schools</span></div></div>
      <div class="col-6 col-md-3"><div class="stat"><i class="bi bi-people"></i><b><?= $fmtInt($stats['candidates']) ?></b><span>Candidates with results</span></div></div>
      <div class="col-6 col-md-3"><div class="stat"><i class="bi bi-graph-up-arrow"></i><b><?= $stats['passrate'] === null ? '&mdash;' : e(fmt_num($stats['passrate'], 1)) . '%' ?></b><span>National pass rate</span></div></div>
    </div>
  </div>
</section>

<section class="home-section" id="how">
  <div class="container">
    <div class="section-head">
      <span class="kicker">Sida loo hubiyo &middot; How it works</span>
      <h2>Your result in three simple steps</h2>
    </div>
    <div class="row g-4">
      <div class="col-md-4"><div class="step-card"><div class="step-no">1</div><i class="bi bi-person-badge"></i><h5>Enter your roll number</h5><p>Use the roll number printed on your examination admission card.</p></div></div>
      <div class="col-md-4"><div class="step-card"><div class="step-no">2</div><i class="bi bi-calendar-check"></i><h5>Choose the year</h5><p>Select the year in which you sat the national secondary examination.</p></div></div>
      <div class="col-md-4"><div class="step-card"><div class="step-no">3</div><i class="bi bi-printer"></i><h5>View &amp; print</h5><p>See your marks, grade and status, and print your official results slip.</p></div></div>
    </div>
  </div>
</section>

<section class="home-section alt" id="regions">
  <div class="container">
    <div class="section-head">
      <span class="kicker">Gobollada &middot; Regions</span>
      <h2>Serving students in every region</h2>
      <p>The national examination is held in schools across all six regions of the Republic of Somaliland.</p>
    </div>
    <div class="row g-3">
      <?php foreach ($regions as $i => $g): ?>
        <div class="col-sm-6 col-lg-4">
          <div class="region-card">
            <div class="region-code"><?= e($g['code']) ?></div>
            <div>
              <h5><?= e($g['name']) ?></h5>
              <?php if (isset($capitals[$g['code']])): ?><div class="small text-muted mb-1"><i class="bi bi-pin-map"></i> Capital: <?= e($capitals[$g['code']]) ?></div><?php endif; ?>
              <div class="small"><span class="badge rounded-pill text-bg-light"><?= (int)$g['districts'] ?> districts</span> <span class="badge rounded-pill text-bg-light"><?= (int)$g['schools'] ?> schools</span></div>
            </div>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
  </div>
</section>

<section class="home-section" id="grading">
  <div class="container">
    <div class="row g-5 align-items-center">
      <div class="col-lg-5">
        <span class="kicker">Qiimaynta &middot; Grading</span>
        <h2 class="mb-3">How results are graded</h2>
        <p class="text-muted">Each subject is marked and your overall percentage decides your grade. A candidate with all subjects marked and an overall percentage at or above the pass mark is awarded <b class="text-green">PASS</b>.</p>
        <ul class="check-list">
          <li><i class="bi bi-check-circle-fill"></i> Marks for every subject you sat</li>
          <li><i class="bi bi-check-circle-fill"></i> Total, percentage and overall grade</li>
          <li><i class="bi bi-check-circle-fill"></i> Absent subjects are clearly marked</li>
        </ul>
        <p class="small text-muted mb-0">The exact scale is set by the Ministry for each examination and is shown on your results slip.</p>
      </div>
      <div class="col-lg-7">
        <div class="grade-grid">
          <?php foreach ($grades as $g): $low = (float)$g['min_percent'] < 50; ?>
            <div class="grade-item<?= $low ? ' low' : '' ?>">
              <div class="g"><?= e($g['grade']) ?></div>
              <div class="d"><?= e($g['description']) ?></div>
              <div class="p"><?= e(fmt_num($g['min_percent'], 0)) ?>%+</div>
            </div>
          <?php endforeach; ?>
        </div>
      </div>
    </div>
  </div>
</section>

<section class="home-section alt" id="faq">
  <div class="container">
    <div class="section-head">
      <span class="kicker">Caawimaad &middot; Help</span>
      <h2>Frequently asked questions</h2>
    </div>
    <div class="row justify-content-center">
      <div class="col-lg-9">
        <div class="accordion faq" id="faqAcc">
          <?php
          $faq = [
            ['I lost my roll number. What should I do?', 'Contact the school where you sat the examination. Your school has the official list of roll numbers and can give it to you.'],
            ['My result says "not found".', 'Check that the roll number is typed exactly as on your admission card and that you selected the correct year. Results also appear only after the Ministry has officially published them.'],
            ['I think there is a mistake in my marks.', 'Speak to your school first. Schools forward correction requests to the Ministry\'s examinations office, which reviews every change.'],
            ['Is my printed slip official?', 'The printed slip shows your officially published result. For certificates and attestations, follow the procedure of the Ministry of Education and Science.'],
            ['Why am I asked to wait before trying again?', 'To protect students\' privacy, the portal limits repeated searches from the same connection. Wait a few minutes and try again.'],
          ];
          foreach ($faq as $i => [$q, $a]): ?>
            <div class="accordion-item">
              <h3 class="accordion-header"><button class="accordion-button<?= $i ? ' collapsed' : '' ?>" type="button" data-bs-toggle="collapse" data-bs-target="#faq<?= $i ?>" aria-expanded="<?= $i ? 'false' : 'true' ?>"><?= e($q) ?></button></h3>
              <div id="faq<?= $i ?>" class="accordion-collapse collapse<?= $i ? '' : ' show' ?>" data-bs-parent="#faqAcc"><div class="accordion-body"><?= e($a) ?></div></div>
            </div>
          <?php endforeach; ?>
        </div>
      </div>
    </div>
  </div>
</section>

<section class="cta-band">
  <div class="container d-flex flex-wrap align-items-center justify-content-between gap-3">
    <div class="d-flex align-items-center gap-3">
      <img src="<?= e(asset('img/flag.svg')) ?>" alt="" width="72" height="36" class="cta-flag">
      <div><h4 class="mb-0">School or Ministry staff?</h4><div class="opacity-75">Sign in to register students, enter marks and publish results.</div></div>
    </div>
    <a class="btn btn-light btn-lg fw-semibold" href="<?= e(url('admin/login.php')) ?>"><i class="bi bi-box-arrow-in-right"></i> Staff Login</a>
  </div>
</section>
<?php public_footer();
