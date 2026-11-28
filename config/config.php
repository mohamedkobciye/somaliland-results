<?php
/**
 * Application configuration.
 * Do NOT edit for production secrets - create config/config.local.php instead
 * (same array shape, only the keys you want to override). Environment variables
 * SLR_DB_HOST, SLR_DB_NAME, SLR_DB_USER, SLR_DB_PASS, SLR_DB_PORT also override.
 */
$config = [
    'db' => [
        'host'    => 'localhost',
        'port'    => 3306,
        'name'    => 'somaliland_results',
        'user'    => 'root',          // XAMPP default
        'pass'    => '',              // XAMPP default
        'charset' => 'utf8mb4',
    ],
    'app' => [
        'name'        => 'National Examination Results Portal',
        'ministry'    => 'Ministry of Education and Science',
        'country'     => 'Republic of Somaliland',
        'timezone'    => 'Africa/Nairobi',
        'debug'       => false,       // true only on a local development machine
        'force_https' => false,       // set true on the production server (adds redirect + HSTS)
        'trust_proxy' => false,       // true only if behind a trusted reverse proxy / load balancer
    ],
    'security' => [
        'session_idle_minutes'  => 30,
        'max_login_attempts'    => 5,    // per account before temporary lock
        'lockout_minutes'       => 15,
        'login_ip_limit'        => 20,   // login POSTs per IP per 15 minutes
        'lookup_max_attempts'   => 25,   // public lookups per IP per 10 minutes
        'lookup_max_failures'   => 8,    // failed lookups per IP per 15 minutes -> blocked
        'min_password_length'   => 10,
    ],
    'backup' => [
        'auto_every_hours' => 24,        // automatic backup when an admin signs in and the last one is older
        'keep'             => 30,        // number of backups to keep
    ],
    'import' => [
        'max_file_mb' => 10,
    ],
];

$local = __DIR__ . '/config.local.php';
if (is_file($local)) {
    $config = array_replace_recursive($config, require $local);
}
foreach (['host' => 'SLR_DB_HOST', 'name' => 'SLR_DB_NAME', 'user' => 'SLR_DB_USER', 'pass' => 'SLR_DB_PASS', 'port' => 'SLR_DB_PORT'] as $k => $env) {
    $v = getenv($env);
    if ($v !== false) { $config['db'][$k] = $v; }
}
return $config;
