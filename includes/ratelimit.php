<?php
declare(strict_types=1);

/**
 * Database-backed fixed-window rate limiter (works on shared hosting / XAMPP, no extensions needed).
 * Used to stop roll-number guessing on the public portal and brute-force logins.
 */
function rl_key(string $ident): string { return substr(hash('sha256', $ident), 0, 40); }

/** Record one hit; returns the hits inside the current window. */
function rl_hit(string $bucket, string $ident, int $windowSec): int
{
    $now = time(); $cut = $now - $windowSec; $k = rl_key($ident);
    db_exec(
        'INSERT INTO rate_limits (bucket, ident, hits, window_start) VALUES (?,?,1,?)
         ON DUPLICATE KEY UPDATE hits = IF(window_start < ?, 1, hits + 1), window_start = IF(window_start < ?, ?, window_start)',
        [$bucket, $k, $now, $cut, $cut, $now]
    );
    if (random_int(1, 200) === 1) { db_exec('DELETE FROM rate_limits WHERE window_start < ?', [$now - 86400]); }
    return rl_count($bucket, $ident, $windowSec);
}

function rl_count(string $bucket, string $ident, int $windowSec): int
{
    $row = db_one('SELECT hits, window_start FROM rate_limits WHERE bucket = ? AND ident = ?', [$bucket, rl_key($ident)]);
    if (!$row || (int)$row['window_start'] < time() - $windowSec) { return 0; }
    return (int)$row['hits'];
}

/** Seconds until the window of this bucket expires (for "try again in" messages). */
function rl_retry_after(string $bucket, string $ident, int $windowSec): int
{
    $row = db_one('SELECT window_start FROM rate_limits WHERE bucket = ? AND ident = ?', [$bucket, rl_key($ident)]);
    return $row ? max(0, (int)$row['window_start'] + $windowSec - time()) : 0;
}

function rl_clear(string $bucket, string $ident): void
{
    db_exec('DELETE FROM rate_limits WHERE bucket = ? AND ident = ?', [$bucket, rl_key($ident)]);
}
