<?php
declare(strict_types=1);

/*
 * Bootstrap: environment, error handling, CORS, session, autoload.
 * Every API request goes through index.php, which includes this file.
 */

define('APP_ROOT', dirname(__DIR__));
define('STORAGE_DIR', APP_ROOT . '/storage');

// ---- .env -------------------------------------------------------------
$envFile = APP_ROOT . '/.env';
if (is_readable($envFile)) {
    foreach (file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        $line = trim($line);
        if ($line === '' || $line[0] === '#' || strpos($line, '=') === false) continue;
        [$k, $v] = array_map('trim', explode('=', $line, 2));
        $v = trim($v, "\"'");
        if (getenv($k) === false) putenv("$k=$v");
    }
}

function env(string $key, $default = null)
{
    $v = getenv($key);
    return $v === false ? $default : $v;
}

// All timestamps are stored in UTC. Calendar dates (deadlines, start/end dates)
// are local Asia/Colombo dates; use App\today() for comparisons.
date_default_timezone_set('UTC');
const LOCAL_TZ = 'Asia/Colombo';

ini_set('display_errors', '0');
error_reporting(E_ALL);

spl_autoload_register(function ($class) {
    if (strpos($class, 'App\\') !== 0) return;
    $path = APP_ROOT . '/src/' . str_replace('\\', '/', substr($class, 4)) . '.php';
    if (is_file($path)) require $path;
});

require APP_ROOT . '/src/helpers.php';

// ---- errors -> JSON ---------------------------------------------------
set_error_handler(function ($severity, $message, $file, $line) {
    if (!(error_reporting() & $severity)) return false;
    throw new ErrorException($message, 0, $severity, $file, $line);
});

set_exception_handler(function (Throwable $e) {
    if ($e instanceof App\HttpException) {
        App\Http::json(array_merge(['success' => false, 'message' => $e->getMessage()], $e->extra), $e->status);
        return;
    }
    error_log('[internfinder] ' . get_class($e) . ': ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
    $msg = env('APP_DEBUG') === '1' ? $e->getMessage() : 'Something went wrong on the server.';
    App\Http::json(['success' => false, 'message' => $msg], 500);
});

// Web requests only: the CLI (migrate.php --jobs) has no headers or session.
if (PHP_SAPI !== 'cli') {
// ---- CORS -------------------------------------------------------------
$allowed = array_filter(array_map('trim', explode(',', (string)env(
    'CORS_ORIGINS',
    'http://localhost:5173,http://127.0.0.1:5173,http://localhost:5174'
))));
$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
if ($origin && in_array($origin, $allowed, true)) {
    header("Access-Control-Allow-Origin: $origin");
    header('Access-Control-Allow-Credentials: true');
    header('Vary: Origin');
}
header('Access-Control-Allow-Headers: Content-Type, X-Requested-With');
header('Access-Control-Allow-Methods: GET, POST, PUT, PATCH, DELETE, OPTIONS');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: same-origin');
header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') header('Strict-Transport-Security: max-age=31536000');
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') {
    http_response_code(204);
    exit;
}

// ---- session ----------------------------------------------------------
$secure = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
session_name('IFSESSID');
session_set_cookie_params([
    'lifetime' => 0,
    'path' => '/',
    'secure' => $secure,
    'httponly' => true,
    'samesite' => 'Lax',
]);
ini_set('session.use_strict_mode', '1');
ini_set('session.gc_maxlifetime', '7200');
session_start();
}
