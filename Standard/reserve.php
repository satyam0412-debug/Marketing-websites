<?php
declare(strict_types=1);

/*
 * Reservation endpoint. The form on contact.html sends the request here as JSON.
 * Checks everything again on the server, then saves it to admin/data/reservations.json
 * (that folder is already blocked from direct web access by admin/data/.htaccess).
 * Place this file in the site root, next to index.html.
 */

date_default_timezone_set('Asia/Tokyo');
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

const DATA_DIR   = __DIR__ . '/admin/data';
const RESV_FILE  = DATA_DIR . '/reservations.json';
const LIMIT_FILE = DATA_DIR . '/reserve-limit.json';
const MAX_SAVED  = 5000;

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

/* Answer the visitor first, then do slow work (sending emails) after the reply has already gone out. */
function respond_then(array $data, callable $after)
{
    $json = (string) json_encode($data, JSON_UNESCAPED_UNICODE);
    ignore_user_abort(true);
    http_response_code(200);
    header('Content-Length: ' . strlen($json));
    header('Connection: close');
    echo $json;
    while (ob_get_level() > 0) {
        @ob_end_flush();
    }
    flush();
    if (function_exists('fastcgi_finish_request')) {
        fastcgi_finish_request();
    }
    @set_time_limit(60);
    $after();
    exit;
}

function clean_text($value, int $max): string
{
    $text = is_string($value) ? trim($value) : '';
    $text = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $text) ?? '';
    return mb_substr($text, 0, $max);
}

/* site-config.js is plain JSON after "window.SITE_CONFIG = ", so PHP can read the hours from it. */
function load_config(): array
{
    $raw = @file_get_contents(__DIR__ . '/site-config.js');
    if ($raw === false) {
        return [];
    }
    $a = strpos($raw, '{');
    $b = strrpos($raw, '}');
    if ($a === false || $b === false || $b < $a) {
        return [];
    }
    $json = json_decode(substr($raw, $a, $b - $a + 1), true);
    return is_array($json) ? $json : [];
}

function to_min(string $hhmm): int
{
    $p = explode(':', $hhmm) + [0, 0];
    return ((int) $p[0]) * 60 + (int) $p[1];
}

/* Max 8 requests per hour from one visitor (stored as a hash, not the real IP). */
function rate_limited(string $ip): bool
{
    $now = time();
    $window = 3600;
    $max = 8;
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
    respond(['ok' => true, 'id' => 'R' . date('ymd') . '-0000']);
}

/* ---------- validate ---------- */

$cfg = load_config();
$rules = array_merge([
    'maxGuests' => 8, 'minNoticeHours' => 3, 'bookAheadDays' => 60,
    'slotMinutes' => 30, 'lastSeatingMinutes' => 60, 'closedDates' => [],
], is_array($cfg['booking'] ?? null) ? $cfg['booking'] : []);

$name  = clean_text($in['name'] ?? '', 80);
$phone = clean_text($in['phone'] ?? '', 40);
$email = clean_text($in['email'] ?? '', 120);
$notes = clean_text($in['notes'] ?? '', 500);
$date  = clean_text($in['date'] ?? '', 10);
$time  = clean_text($in['time'] ?? '', 5);
$guests = (int) ($in['guests'] ?? 0);
$lang  = in_array($in['lang'] ?? '', ['en', 'ja', 'ne', 'ko', 'vi', 'zh'], true) ? $in['lang'] : 'en';

if ($name === '' || !preg_match('/^[0-9+\-\s().]{8,40}$/', $phone) || strlen(preg_replace('/\D/', '', $phone) ?? '') < 8
    || !filter_var($email, FILTER_VALIDATE_EMAIL) || empty($in['consent'])
    || $guests < 1 || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || !preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $time)) {
    fail('invalid');
}
if ($guests > (int) $rules['maxGuests']) {
    fail('invalid');
}

$tz = new DateTimeZone('Asia/Tokyo');
$when = DateTimeImmutable::createFromFormat('Y-m-d H:i', $date . ' ' . $time, $tz);
$dayStart = DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $date . ' 00:00:00', $tz);
if (!$when || !$dayStart || $dayStart->format('Y-m-d') !== $date) {
    fail('invalid');
}

/* Day and time must be open, on the slot grid, with enough notice, and not too far ahead. */
$days = $cfg['hours']['days'] ?? null;
$h = (is_array($days) && is_array($days[(int) $dayStart->format('N') - 1] ?? null))
    ? $days[(int) $dayStart->format('N') - 1]
    : ['open' => true, 'from' => '11:00', 'to' => '22:00'];

$m = to_min($time);
$from = to_min((string) ($h['from'] ?? '11:00'));
$last = to_min((string) ($h['to'] ?? '22:00')) - (int) $rules['lastSeatingMinutes'];
$slot = max(1, (int) $rules['slotMinutes']);

$ok = !empty($h['open'])
    && !in_array($date, (array) $rules['closedDates'], true)
    && $m >= $from && $m <= $last && (($m - $from) % $slot) === 0
    && $when->getTimestamp() - time() >= (int) $rules['minNoticeHours'] * 3600
    && $when->getTimestamp() <= time() + ((int) $rules['bookAheadDays'] + 1) * 86400;

if (!$ok) {
    fail('unavailable', 409);
}

if (rate_limited($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0')) {
    fail('limit', 429);
}

/* ---------- save ---------- */

if (!is_dir(DATA_DIR) && !@mkdir(DATA_DIR, 0755, true)) {
    fail('server', 500);
}

$record = [
    'id'      => 'R' . date('ymd') . '-' . strtoupper(bin2hex(random_bytes(2))),
    'created' => date('c'),
    'status'  => 'pending',
    'date'    => $date,
    'time'    => $time,
    'guests'  => $guests,
    'name'    => $name,
    'phone'   => $phone,
    'email'   => $email,
    'notes'   => $notes,
    'lang'    => $lang,
];

$fh = @fopen(RESV_FILE, 'c+');
if (!$fh) {
    fail('server', 500);
}
flock($fh, LOCK_EX);
$list = json_decode((string) stream_get_contents($fh), true);
$list = is_array($list) ? $list : [];

/* Same person sending the same request twice (double click): return the first one. */
foreach ($list as $r) {
    if (($r['status'] ?? '') === 'pending' && ($r['email'] ?? '') === $email
        && ($r['date'] ?? '') === $date && ($r['time'] ?? '') === $time) {
        flock($fh, LOCK_UN);
        fclose($fh);
        respond(['ok' => true, 'id' => (string) ($r['id'] ?? $record['id'])]);
    }
}
$plan  = require __DIR__ . '/admin/config.php';
$seats = (int) ($plan['seats_per_day'] ?? 0);
if ($seats > 0) {
    $booked = 0;
    foreach ($list as $r) {
        if (($r['date'] ?? '') === $date && ($r['status'] ?? '') !== 'cancelled') {
            $booked += (int) ($r['guests'] ?? 0);
        }
    }
    if ($booked + $guests > $seats) {
        flock($fh, LOCK_UN);
        fclose($fh);
        fail('unavailable', 409);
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

/* Emails (settings in admin/mail-config.php). A failed email never loses the booking. */
respond_then(['ok' => true, 'id' => $record['id']], static function () use ($record): void {
    try {
        require_once __DIR__ . '/admin/mailer.php';
        mh_notify_new($record);
        mh_notify_customer($record, 'received');
    } catch (Throwable $e) {
        // ignore: the request is already saved
    }
});
