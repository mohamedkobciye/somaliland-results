<?php
declare(strict_types=1);

/** Role-based access control: permission => roles allowed. */
const PERMISSIONS = [
    'dashboard'      => ['super_admin', 'ministry_admin', 'regional_officer', 'school_officer'],
    'students'       => ['super_admin', 'ministry_admin', 'regional_officer', 'school_officer'],
    'marks'          => ['super_admin', 'ministry_admin', 'regional_officer', 'school_officer'],
    'reports'        => ['super_admin', 'ministry_admin', 'regional_officer', 'school_officer'],
    'exams'          => ['super_admin', 'ministry_admin'],
    'publish'        => ['super_admin', 'ministry_admin'],
    'geography'      => ['super_admin', 'ministry_admin'],
    'audit'          => ['super_admin', 'ministry_admin'],
    'users'          => ['super_admin'],
    'backups'        => ['super_admin'],
];

function current_user(): ?array
{
    if (array_key_exists('CURRENT_USER', $GLOBALS)) { return $GLOBALS['CURRENT_USER']; }
    $u = null;
    if (!empty($_SESSION['uid'])) {
        $idle = (int)cfg('security.session_idle_minutes') * 60;
        if (isset($_SESSION['last_activity']) && time() - $_SESSION['last_activity'] > $idle) {
            $_SESSION = [];
            session_regenerate_id(true);
            flash('warn', 'Your session expired due to inactivity. Please sign in again.');
        } else {
            $u = db_one(
                'SELECT u.*, r.name AS region_name, s.name AS school_name
                   FROM users u LEFT JOIN regions r ON r.id = u.region_id LEFT JOIN schools s ON s.id = u.school_id
                  WHERE u.id = ? AND u.is_active = 1',
                [(int)$_SESSION['uid']]
            );
            if ($u) { $_SESSION['last_activity'] = time(); } else { unset($_SESSION['uid']); }
        }
    }
    return $GLOBALS['CURRENT_USER'] = $u;
}

function can(string $perm): bool
{
    $u = current_user();
    return $u !== null && in_array($u['role'], PERMISSIONS[$perm] ?? [], true);
}

function require_login(): array
{
    $u = current_user();
    if (!$u) { redirect('admin/login.php'); }
    $script = basename($_SERVER['SCRIPT_NAME'] ?? '');
    if ($u['must_change_pw'] && !in_array($script, ['profile.php', 'logout.php'], true)) {
        flash('warn', 'You must change your password before continuing.');
        redirect('admin/profile.php');
    }
    return $u;
}

function require_perm(string $perm): array
{
    $u = require_login();
    if (!can($perm)) { forbidden(); }
    return $u;
}

function password_policy_error(string $pw): ?string
{
    $min = (int)cfg('security.min_password_length');
    if (mb_strlen($pw) < $min) { return "Password must be at least $min characters."; }
    if (!preg_match('/[A-Za-z]/', $pw) || !preg_match('/\d/', $pw)) { return 'Password must contain letters and numbers.'; }
    return null;
}

/**
 * Attempt a login. Returns [bool ok, string message].
 * Protects against brute force with per-IP rate limiting and per-account lockout.
 */
function login_attempt(string $username, string $password): array
{
    $ip = client_ip();
    $limit = (int)cfg('security.login_ip_limit');
    if (rl_count('login_ip', $ip, 900) >= $limit) {
        return [false, 'Too many sign-in attempts. Please wait a few minutes and try again.'];
    }
    rl_hit('login_ip', $ip, 900);

    $u = db_one('SELECT * FROM users WHERE username = ?', [$username]);
    $dummy = '$2y$10$Z9GIkiUfZYNpkt2gK56IIOhib6GEqX7oAqfA99qfOvn2wOXvwuwOe'; // constant-time-ish for unknown users
    $hash = $u['password_hash'] ?? $dummy;
    $valid = password_verify($password, $hash);

    if (!$u || !$u['is_active']) { password_verify($password, $dummy); return [false, 'Invalid username or password.']; }
    if ($u['locked_until'] && strtotime($u['locked_until']) > time()) {
        return [false, 'This account is temporarily locked after repeated failed attempts. Try again later.'];
    }
    if (!$valid) {
        $n = (int)$u['failed_attempts'] + 1;
        if ($n >= (int)cfg('security.max_login_attempts')) {
            db_exec('UPDATE users SET failed_attempts = 0, locked_until = ? WHERE id = ?',
                [date('Y-m-d H:i:s', time() + 60 * (int)cfg('security.lockout_minutes')), $u['id']]);
            $GLOBALS['CURRENT_USER'] = ['id' => $u['id'], 'username' => $u['username']];
            audit('login_locked', 'user', $u['id'], 'Account locked after failed attempts');
            unset($GLOBALS['CURRENT_USER']);
        } else {
            db_exec('UPDATE users SET failed_attempts = ? WHERE id = ?', [$n, $u['id']]);
        }
        audit('login_failed', 'user', $u['id'], 'Wrong password');
        unset($GLOBALS['CURRENT_USER']);
        return [false, 'Invalid username or password.'];
    }

    if (password_needs_rehash($u['password_hash'], PASSWORD_DEFAULT)) {
        db_exec('UPDATE users SET password_hash = ? WHERE id = ?', [password_hash($password, PASSWORD_DEFAULT), $u['id']]);
    }
    db_exec('UPDATE users SET failed_attempts = 0, locked_until = NULL, last_login_at = NOW(), last_login_ip = ? WHERE id = ?', [$ip, $u['id']]);
    session_regenerate_id(true);                      // prevent session fixation
    $_SESSION['uid'] = (int)$u['id'];
    $_SESSION['last_activity'] = time();
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
    unset($GLOBALS['CURRENT_USER']);
    current_user();
    audit('login', 'user', $u['id'], 'Signed in');
    return [true, 'ok'];
}

function logout_user(): void
{
    if (current_user()) { audit('logout', 'user', $_SESSION['uid'] ?? null); }
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'] ?? '', $p['secure'], $p['httponly']);
    }
    session_destroy();
}

// ---------------------------------------------------------- data scoping
/**
 * SQL fragment restricting rows to the user's authorised geography.
 * Queries using it must alias schools as "sc" and districts as "d".
 * Returns [sqlFragment, params]; the fragment starts with " AND ".
 */
function scope_sql(?array $u = null): array
{
    $u = $u ?? current_user();
    if (!$u) { return [' AND 1=0', []]; }
    if ($u['role'] === 'regional_officer') {
        return $u['region_id'] ? [' AND d.region_id = ?', [(int)$u['region_id']]] : [' AND 1=0', []];
    }
    if ($u['role'] === 'school_officer') {
        return $u['school_id'] ? [' AND sc.id = ?', [(int)$u['school_id']]] : [' AND 1=0', []];
    }
    return ['', []];
}

function school_in_scope(int $schoolId): bool
{
    [$w, $p] = scope_sql();
    return (bool)db_one('SELECT sc.id FROM schools sc JOIN districts d ON d.id = sc.district_id WHERE sc.id = ?' . $w, array_merge([$schoolId], $p));
}

function registration_in_scope(int $regId): ?array
{
    [$w, $p] = scope_sql();
    return db_one(
        'SELECT r.*, s.full_name, s.school_id FROM registrations r
           JOIN students s ON s.id = r.student_id
           JOIN schools sc ON sc.id = s.school_id JOIN districts d ON d.id = sc.district_id
          WHERE r.id = ?' . $w, array_merge([$regId], $p));
}

function student_in_scope(int $studentId): ?array
{
    [$w, $p] = scope_sql();
    return db_one(
        'SELECT s.* FROM students s JOIN schools sc ON sc.id = s.school_id JOIN districts d ON d.id = sc.district_id
          WHERE s.id = ?' . $w, array_merge([$studentId], $p));
}
