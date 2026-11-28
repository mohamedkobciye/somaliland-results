<?php
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';

$token = $_GET['t'] ?? '';
$regId = (is_string($token) && preg_match('/^[a-f0-9]{32}$/', $token)) ? ($_SESSION['views'][$token] ?? null) : null;
// Results are only reachable through an unguessable, session-bound token created by a successful lookup.
$r = $regId ? result_fetch((int)$regId, true) : null;
if (!$r) {
    http_response_code(404);
    public_header('Result not available');
    echo '<main class="container py-5 text-center"><h2 class="text-navy">Result not available</h2><p class="text-muted">This link has expired or the result is not published. Please search again.</p><a class="btn btn-navy" href="' . e(url('index.php')) . '">Back to results search</a></main>';
    public_footer();
    exit;
}

public_header('Results - ' . $r['roll_number']);
?>
<main class="container py-4">
  <div class="d-flex flex-wrap gap-2 justify-content-between align-items-center mb-3 no-print">
    <a class="btn btn-outline-secondary btn-sm" href="<?= e(url('index.php')) ?>"><i class="bi bi-arrow-left"></i> New search</a>
    <?php if ($r['complete']): ?>
    <a class="btn btn-green" href="<?= e(url('slip.php?t=' . $token . '&autoprint=1')) ?>" target="_blank" rel="noopener"><i class="bi bi-printer"></i> Print results slip</a>
    <?php endif; ?>
  </div>

  <div class="result-card">
    <div class="result-head d-flex flex-wrap justify-content-between align-items-center">
      <div><div class="small opacity-75"><?= e(cfg('app.ministry')) ?></div><div class="fs-5 fw-bold">Examination Results <?= e($r['year']) ?></div></div>
      <img src="<?= e(asset('img/logo.png')) ?>" alt="" width="46" height="46">
    </div>
    <div class="p-4">
      <h6 class="text-navy text-uppercase small fw-bold mb-3">Student information</h6>
      <?= result_student_block($r) ?>

      <?php if (!$r['complete']): ?>
        <div class="alert alert-warning mt-3 mb-0"><i class="bi bi-hourglass-split"></i>
          The results for this candidate are not yet complete. Please contact your school or the Ministry of Education for details.</div>
      <?php else: ?>
        <h6 class="text-navy text-uppercase small fw-bold mt-4 mb-3">Subject results</h6>
        <?= result_subjects_table($r) ?>
        <h6 class="text-navy text-uppercase small fw-bold mt-4 mb-3">Final result</h6>
        <?= result_summary_block($r) ?>
        <p class="small text-muted mt-3 mb-0"><strong>Grading key:</strong> <?= result_grade_key($r) ?></p>
      <?php endif; ?>
    </div>
  </div>
</main>
<?php public_footer();
