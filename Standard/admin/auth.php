<?php
declare(strict_types=1);

const ROOT = __DIR__ . '/..';
const DATA = __DIR__ . '/data';

$config = require __DIR__ . '/config.php';

$https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';

ini_set('session.use_strict_mode', '1');
session_name('mh_admin');
session_set_cookie_params([
    'lifetime' => 0,
    'path'     => '/',
    'secure'   => $https,
    'httponly' => true,
    'samesite' => 'Strict',
]);
session_start();

if (isset($_SESSION['seen']) && time() - (int) $_SESSION['seen'] > 7200) {
    $_SESSION = [];
}
$_SESSION['seen'] = time();

header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
header("Content-Security-Policy: default-src 'self'; img-src 'self' data:; frame-ancestors 'none'; form-action 'self'");
header('Cache-Control: no-store');

if (!is_dir(DATA)) {
    @mkdir(DATA, 0750, true);
}
if (is_dir(DATA) && !is_file(DATA . '/.htaccess')) {
    @file_put_contents(DATA . '/.htaccess', "Require all denied\n");
}

function e(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function csrf_token(): string
{
    return $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
}

function json_out(array $payload, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit;
}

function fail(string $message, int $status = 422): never
{
    json_out(['error' => $message], $status);
}

function require_api(): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        fail('POST only.', 405);
    }
    if (empty($_SESSION['ok'])) {
        fail('Your session expired. Log in again in a new tab, then press Save here.', 401);
    }
    $sent = (string) ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    if (!hash_equals(csrf_token(), $sent)) {
        fail('Security check failed. Reload the page.', 419);
    }
}

function attempts_load(): array
{
    $raw = @file_get_contents(DATA . '/attempts.json');
    $data = $raw ? json_decode($raw, true) : [];
    return is_array($data) ? $data : [];
}

function attempts_save(array $data): void
{
    @file_put_contents(DATA . '/attempts.json', json_encode($data), LOCK_EX);
}

function login_blocked(string $ip): bool
{
    $recent = array_filter(attempts_load()[$ip] ?? [], static fn ($t) => $t > time() - 900);
    return count($recent) >= 5;
}

function login_failed(string $ip): void
{
    $data = attempts_load();
    foreach ($data as $key => $times) {
        $data[$key] = array_values(array_filter($times, static fn ($t) => $t > time() - 900));
        if ($data[$key] === []) {
            unset($data[$key]);
        }
    }
    $data[$ip][] = time();
    attempts_save($data);
}

function login_clear(string $ip): void
{
    $data = attempts_load();
    unset($data[$ip]);
    attempts_save($data);
}

function password_ok(string $given, string $stored): bool
{
    if (str_starts_with($stored, '$2y$') || str_starts_with($stored, '$argon2')) {
        return password_verify($given, $stored);
    }
    return strlen($stored) >= 8 && $stored !== 'change-me-now' && hash_equals($stored, $given);
}
