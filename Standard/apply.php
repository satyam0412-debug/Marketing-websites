<?php
declare(strict_types=1);

/*
 * Job application endpoint. The form on recruit.html sends the application here as JSON.
 * Checks everything again on the server, then saves it to admin/data/applications.json
 * (that folder is already blocked from direct web access by admin/data/.htaccess).
 * Place this file in the site root, next to reserve.php.
 */

date_default_timezone_set('Asia/Tokyo');
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

const DATA_DIR   = __DIR__ . '/admin/data';
const APPL_FILE  = DATA_DIR . '/applications.json';
const LIMIT_FILE = DATA_DIR . '/apply-limit.json';
const MAX_SAVED  = 2000;
const MIN_AGE    = 15;                       // change here and in recruit.html (min="15") if needed
const POSITIONS  = ['kitchen', 'hall', 'any'];

function respond(array $data, int $http = 200)
{
    http_response_code($http);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

function fail(string $code, int $http = 400)
{
    respond(['ok' => false, 'error' => $code], $http);
}

function clean_text($value, int $max): string
{
    $text = is_string($value) ? trim($value) : '';
    $text = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $text) ?? '';
    return mb_substr($text, 0, $max);
}

/* Max 5 applications per hour from one visitor (stored as a hash, not the real IP). */
function rate_limited(string $ip): bool
{
    $now = time();
    $window = 3600;
    $max = 5;
    $fh = @fopen(LIMIT_FILE, 'c+');
    if (!$fh) {
        return false;
    }
    flock($fh, LOCK_EX);
    $all = json_decode((string) stream_get_contents($fh), true);
    $all = is_array($all) ? $all : [];
    $key = hash('sha256', $ip);

    foreach ($all as $k => $times) {
        $times = array_values(array_filter(is_array($times) ? $times : [], fn ($t) => $t > $now - $window));
        if ($times) {
            $all[$k] = $times;
        } else {
            unset($all[$k]);
        }
    }
    $hits = $all[$key] ?? [];
    $limited = count($hits) >= $max;
    if (!$limited) {
        $hits[] = $now;
        $all[$key] = $hits;
    }
    ftruncate($fh, 0);
    rewind($fh);
    fwrite($fh, json_encode($all));
    flock($fh, LOCK_UN);
    fclose($fh);
    return $limited;
}

/* ---------- request checks ---------- */

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    fail('method', 405);
}

/* Only accept requests sent from this same site. */
$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
if ($origin !== '') {
    $originHost = strtolower((string) parse_url($origin, PHP_URL_HOST));
    $siteHost = strtolower((string) preg_replace('/:\d+$/', '', $_SERVER['HTTP_HOST'] ?? ''));
    if ($originHost !== $siteHost) {
        fail('origin', 403);
    }
}

$body = file_get_contents('php://input', false, null, 0, 20000);
$in = json_decode((string) $body, true, 8);
if (!is_array($in)) {
    fail('invalid');
}

/* Honeypot: a real visitor never fills this. Pretend it worked, save nothing. */
if (!empty($in['website'])) {
    respond(['ok' => true, 'id' => 'A' . date('ymd') . '-0000']);
}

/* ---------- validate ---------- */

$name     = clean_text($in['name'] ?? '', 80);
$phone    = clean_text($in['phone'] ?? '', 40);
$email    = clean_text($in['email'] ?? '', 120);
$message  = clean_text($in['message'] ?? '', 500);
$age      = (int) ($in['age'] ?? 0);
$position = in_array($in['position'] ?? '', POSITIONS, true) ? (string) $in['position'] : '';
$lang     = in_array($in['lang'] ?? '', ['en', 'ja', 'ne', 'ko', 'vi', 'zh'], true) ? $in['lang'] : 'en';

if ($name === '' || $age < MIN_AGE || $age > 99 || $position === ''
    || !preg_match('/^[0-9+\-\s().]{8,40}$/', $phone) || strlen(preg_replace('/\D/', '', $phone) ?? '') < 8
    || !filter_var($email, FILTER_VALIDATE_EMAIL) || empty($in['consent'])) {
    fail('invalid');
}

if (rate_limited($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0')) {
    fail('limit', 429);
}

/* ---------- save ---------- */

if (!is_dir(DATA_DIR) && !@mkdir(DATA_DIR, 0755, true)) {
    fail('server', 500);
}

$record = [
    'id'       => 'A' . date('ymd') . '-' . strtoupper(bin2hex(random_bytes(2))),
    'created'  => date('c'),
    'status'   => 'new',
    'name'     => $name,
    'age'      => $age,
    'phone'    => $phone,
    'email'    => $email,
    'position' => $position,
    'message'  => $message,
    'lang'     => $lang,
];

$fh = @fopen(APPL_FILE, 'c+');
if (!$fh) {
    fail('server', 500);
}
flock($fh, LOCK_EX);
$list = json_decode((string) stream_get_contents($fh), true);
$list = is_array($list) ? $list : [];

/* Same person sending the same application twice (double click): return the first one. */
foreach ($list as $r) {
    if (($r['status'] ?? '') === 'new' && ($r['email'] ?? '') === $email && ($r['position'] ?? '') === $position) {
        flock($fh, LOCK_UN);
        fclose($fh);
        respond(['ok' => true, 'id' => (string) ($r['id'] ?? $record['id'])]);
    }
}

if (count($list) >= MAX_SAVED) {
    flock($fh, LOCK_UN);
    fclose($fh);
    fail('server', 500);
}

$list[] = $record;
$json = json_encode($list, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
ftruncate($fh, 0);
rewind($fh);
$written = $json !== false && fwrite($fh, $json) !== false;
fflush($fh);
flock($fh, LOCK_UN);
fclose($fh);

if (!$written) {
    fail('server', 500);
}
respond(['ok' => true, 'id' => $record['id']]);