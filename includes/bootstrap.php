<?php
declare(strict_types=1);

// Loaded at the top of every page: settings, session, database and helpers.

$GLOBALS['app_config'] = require __DIR__ . '/../config.php';

function cfg(string $key)
{
    return $GLOBALS['app_config'][$key] ?? null;
}

// ---- Never show error details to the browser ----
ini_set('display_errors', '0');
ini_set('log_errors', '1');

// One timezone for PHP and the database (db() below sets the same offset on the connection).
date_default_timezone_set((string) (cfg('timezone') ?: 'UTC'));

$isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['SERVER_PORT'] ?? '') === '443');

// ---- Security headers (no inline scripts or styles are used anywhere) ----
header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
header("Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self' data:; "
     . "object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'none'");
// Pages show private data: never let the browser or a proxy cache them
// (stops the Back button showing a page after sign-out).
header('Cache-Control: no-store, max-age=0');
if ($isHttps) {
    header('Strict-Transport-Security: max-age=31536000');
}

// ---- Session ----
ini_set('session.use_strict_mode', '1');   // refuse session IDs the server did not create
ini_set('session.use_only_cookies', '1');
ini_set('session.use_trans_sid', '0');
ini_set('session.sid_length', '48');
ini_set('session.sid_bits_per_character', '6');
session_name((string) cfg('session_name'));
session_set_cookie_params([
    'lifetime' => 0,
    'path'     => (rtrim((string) cfg('base_url'), '/') ?: '') . '/',
    'httponly' => true,
    'samesite' => 'Lax',
    'secure'   => $isHttps,
]);
session_start();

// ---- Friendly error page (details go to the PHP error log, not the screen) ----
set_exception_handler(function (Throwable $e): void {
    error_log('[ticketing] ' . get_class($e) . ': ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
    // Command line (the scheduled task cron/run.php, restore): plain text and exit code 1, so Windows Task
    // Scheduler shows "Last Run Result" as a failure instead of success (e.g. while MySQL is not running).
    if (PHP_SAPI === 'cli') {
        fwrite(STDERR, 'FAILED: ' . get_class($e) . ': ' . $e->getMessage() . "\n");
        exit(1);
    }
    if (!headers_sent()) {
        http_response_code(500);
    }
    echo '<!doctype html><meta charset="utf-8"><title>Error</title>'
       . '<h1>Something went wrong</h1>'
       . '<p>The system could not complete your request. Please contact your administrator.</p>'
       . '<p><small>Setting this up? Check that MySQL is running and that config.php and the '
       . 'database are set up correctly.</small></p>';
});

// ---- Database (PDO, prepared statements only) ----
function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $c = cfg('db');
        $dsn = "mysql:host={$c['host']};port={$c['port']};dbname={$c['name']};charset={$c['charset']}";
        $pdo = new PDO($dsn, $c['user'], $c['pass'], [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);
        // NOW() and CURRENT_TIMESTAMP must match PHP's clock. date('P') is "+08:00" style, never user input.
        $pdo->prepare('SET time_zone = ?')->execute([date('P')]);
    }
    return $pdo;
}

require __DIR__ . '/helpers.php';
require __DIR__ . '/../lib/permissions.php';   // Roles & permissions: user_can(), require_permission()
