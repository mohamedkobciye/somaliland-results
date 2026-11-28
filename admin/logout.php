<?php
declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';
if (is_post()) { csrf_verify(); logout_user(); }
redirect('admin/login.php');
