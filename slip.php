<?php
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';

$token = $_GET['t'] ?? '';
$regId = (is_string($token) && preg_match('/^[a-f0-9]{32}$/', $token)) ? ($_SESSION['views'][$token] ?? null) : null;
$r = $regId ? result_fetch((int)$regId, true) : null;
if (!$r || !$r['complete']) { not_found(); }

public_header('Results slip - ' . $r['roll_number']);
?>
<main class="container py-4">
  <div class="text-center mb-3 no-print">
    <button class="btn btn-navy" data-print type="button"><i class="bi bi-printer"></i> Print / Save as PDF</button>
    <a class="btn btn-outline-secondary" href="<?= e(url('result.php?t=' . $token)) ?>">Back</a>
  </div>
  <?= result_slip_html($r) ?>
</main>
<?php page_foot();
