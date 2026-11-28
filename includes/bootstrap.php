<?php
declare(strict_types=1);
/**
 * Core bootstrap: configuration, session, security headers, DB helpers, utilities.
 * Every page includes this first.
 */
if (!defined('APP_ROOT')) { define('APP_ROOT', dirname(__DIR__)); }
$GLOBALS['CONFIG'] = require APP_ROOT . '/config/config.php';
date_default_timezone_set(cfg('app.timezone'));

error_reporting(E_ALL);
ini_set('display_errors', cfg('app.debug') ? '1' : '0');
ini_set('log_errors', '1');

// ------------------------------------------------------------------ helpers
function cfg(string $path, $default = null)
{
    $v = $GLOBALS['CONFIG'];
    foreach (explode('.', $path) as $p) {
        if (!is_array($v) || !array_key_exists($p, $v)) { return $default; }
        $v = $v[$p];
    }
    return $v;
}

/** HTML-escape for output (XSS protection). */
function e($v): string { return htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }

function is_https(): bool
{
    if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') { return true; }
    if (cfg('app.trust_proxy') && ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https') { return true; }
    return false;
}

function client_ip(): string
{
    if (cfg('app.trust_proxy') && !empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
        $ip = trim(explode(',', $_SERVER['HTTP_X_FORWARDED_FOR'])[0]);
        if (filter_var($ip, FILTER_VALIDATE_IP)) { return $ip; }
    }
    return $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
}

/** Web base path of the application root, e.g. "" or "/somaliland-results". */
function base_path(): string
{
    static $b = null;
    if ($b === null) {
        $dir = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/'));
        if (substr($dir, -6) === '/admin') { $dir = substr($dir, 0, -6); }
        $b = rtrim($dir, '/');
    }
    return $b;
}
function url(string $path = ''): string { return base_path() . '/' . ltrim($path, '/'); }
function asset(string $path): string { return url('assets/' . ltrim($path, '/')); }
function redirect(string $path): void
{
    header('Location: ' . (preg_match('#^https?://#', $path) ? '/' : url($path)));
    exit;
}

// ------------------------------------------------------- HTTPS + headers
if (PHP_SAPI !== 'cli') {
    if (cfg('app.force_https') && !is_https()) {
        $host = $_SERVER['HTTP_HOST'] ?? '';
        if (preg_match('/^[A-Za-z0-9.\-:\[\]]+$/', $host)) {
            header('Location: https://' . $host . ($_SERVER['REQUEST_URI'] ?? '/'), true, 301);
        }
        exit;
    }
    if (is_https()) { header('Strict-Transport-Security: max-age=31536000; includeSubDomains'); }
    header("Content-Security-Policy: default-src 'self'; img-src 'self' data:; style-src 'self' 'unsafe-inline'; script-src 'self'; font-src 'self'; object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'none'");
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: same-origin');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
    header_remove('X-Powered-By');

    session_name('SLRSESS');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => base_path() === '' ? '/' : base_path() . '/',
        'secure'   => is_https(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    session_start();
}

// ----------------------------------------------------------------- database
function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $c = cfg('db');
        $dsn = "mysql:host={$c['host']};port={$c['port']};dbname={$c['name']};charset={$c['charset']}";
        try {
            $pdo = new PDO($dsn, $c['user'], $c['pass'], [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,   // real prepared statements: SQL-injection safe
            ]);
            $pdo->exec("SET time_zone = '" . date('P') . "'");
        } catch (PDOException $ex) {
            error_log('DB connection failed: ' . $ex->getMessage());
            http_response_code(503);
            exit(cfg('app.debug') ? 'Database error: ' . e($ex->getMessage()) : 'The service is temporarily unavailable. Please try again later.');
        }
    }
    return $pdo;
}
function db_all(string $sql, array $p = []): array { $s = db()->prepare($sql); $s->execute($p); return $s->fetchAll(); }
function db_one(string $sql, array $p = []): ?array { $s = db()->prepare($sql); $s->execute($p); $r = $s->fetch(); return $r === false ? null : $r; }
function db_val(string $sql, array $p = []) { $s = db()->prepare($sql); $s->execute($p); $r = $s->fetchColumn(); return $r === false ? null : $r; }
function db_exec(string $sql, array $p = []): int { $s = db()->prepare($sql); $s->execute($p); return $s->rowCount(); }
function db_insert_id(): int { return (int)db()->lastInsertId(); }

function setting(string $k, $default = null)
{
    $v = db_val('SELECT v FROM settings WHERE k = ?', [$k]);
    return $v === null ? $default : $v;
}
function set_setting(string $k, string $v): void
{
    db_exec('INSERT INTO settings (k, v) VALUES (?, ?) ON DUPLICATE KEY UPDATE v = VALUES(v)', [$k, $v]);
}

// --------------------------------------------------------------- CSRF + flash
function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) { $_SESSION['csrf'] = bin2hex(random_bytes(32)); }
    return $_SESSION['csrf'];
}
function csrf_field(): string { return '<input type="hidden" name="_csrf" value="' . e(csrf_token()) . '">'; }
function csrf_verify(): void
{
    $t = $_POST['_csrf'] ?? '';
    if (!is_string($t) || !hash_equals($_SESSION['csrf'] ?? '', $t)) {
        http_response_code(419);
        exit('Security token expired or invalid. Go back, refresh the page and try again.');
    }
}
function is_post(): bool { return ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST'; }

function flash(string $type, string $msg): void { $_SESSION['flash'][] = [$type, $msg]; }
function flash_render(): string
{
    $out = '';
    foreach ($_SESSION['flash'] ?? [] as [$t, $m]) {
        $cls = ['ok' => 'success', 'err' => 'danger', 'warn' => 'warning', 'info' => 'info'][$t] ?? 'info';
        $out .= '<div class="alert alert-' . $cls . ' alert-dismissible fade show" role="alert">' . e($m)
              . '<button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button></div>';
    }
    unset($_SESSION['flash']);
    return $out;
}

// --------------------------------------------------------------- misc utils
function fmt_num($n, int $dp = 2): string
{
    if ($n === null || $n === '') { return '-'; }
    $s = number_format((float)$n, $dp, '.', '');
    return $dp > 0 ? rtrim(rtrim($s, '0'), '.') : $s;
}
function fmt_dt(?string $d): string { return $d ? date('d M Y H:i', strtotime($d)) : '-'; }
function role_label(string $r): string
{
    return ['super_admin' => 'Super Administrator', 'ministry_admin' => 'Ministry Administrator',
            'regional_officer' => 'Regional Officer', 'school_officer' => 'School Officer'][$r] ?? $r;
}
function paginate(int $total, int $perPage, int $page): array
{
    $pages = max(1, (int)ceil($total / $perPage));
    $page = min(max(1, $page), $pages);
    return ['page' => $page, 'pages' => $pages, 'offset' => ($page - 1) * $perPage, 'per' => $perPage, 'total' => $total];
}
function pager_html(array $pg): string
{
    if ($pg['pages'] <= 1) { return ''; }
    $q = $_GET; $out = '<nav><ul class="pagination pagination-sm flex-wrap">';
    $lo = max(1, $pg['page'] - 3); $hi = min($pg['pages'], $pg['page'] + 3);
    $link = function (int $p, string $label, bool $active = false, bool $disabled = false) use ($q) {
        $q['page'] = $p;
        return '<li class="page-item' . ($active ? ' active' : '') . ($disabled ? ' disabled' : '') . '"><a class="page-link" href="?' . e(http_build_query($q)) . '">' . $label . '</a></li>';
    };
    $out .= $link(max(1, $pg['page'] - 1), '&laquo;', false, $pg['page'] <= 1);
    for ($i = $lo; $i <= $hi; $i++) { $out .= $link($i, (string)$i, $i === $pg['page']); }
    $out .= $link(min($pg['pages'], $pg['page'] + 1), '&raquo;', false, $pg['page'] >= $pg['pages']);
    return $out . '</ul></nav>';
}
function post_str(string $k, int $max = 255): string
{
    $v = $_POST[$k] ?? '';
    return is_string($v) ? mb_substr(trim($v), 0, $max) : '';
}
function get_int(string $k, int $default = 0): int { return isset($_GET[$k]) && is_numeric($_GET[$k]) ? (int)$_GET[$k] : $default; }
function post_int(string $k, int $default = 0): int { return isset($_POST[$k]) && is_numeric($_POST[$k]) ? (int)$_POST[$k] : $default; }
function not_found(): void { http_response_code(404); exit('Not found.'); }
function forbidden(): void { http_response_code(403); exit('You do not have permission to access this resource.'); }

require_once __DIR__ . '/audit.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/ratelimit.php';
require_once __DIR__ . '/grading.php';
require_once __DIR__ . '/tabular.php';
require_once __DIR__ . '/backup.php';
require_once __DIR__ . '/layout.php';
require_once __DIR__ . '/resultview.php';
