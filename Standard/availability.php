<?php
declare(strict_types=1);

/*
 * Availability endpoint. The calendar on contact.html calls this to get O / △ / X for each day.
 * Returns only marks (no names or emails), e.g. {"2026-10-23":"△","2026-10-30":"O"}.
 * Place this file in the site root, next to reserve.php.
 */

date_default_timezone_set('Asia/Tokyo');
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

/* Settings live in admin/config.php (seats_per_day, few_left_seats). 0 seats = no limit. */
$plan  = require __DIR__ . '/admin/config.php';
$seats = (int) ($plan['seats_per_day'] ?? 0);
$few   = (int) ($plan['few_left_seats'] ?? 0);

$list = json_decode((string) @file_get_contents(__DIR__ . '/admin/data/reservations.json'), true);
$list = is_array($list) ? $list : [];

/* Add up guests per date. Cancelled bookings do not use seats; pending and confirmed do. */
$booked = [];
$today  = date('Y-m-d');
foreach ($list as $r) {
    $d = (string) ($r['date'] ?? '');
    if ($d < $today || ($r['status'] ?? '') === 'cancelled') {
        continue;
    }
    $booked[$d] = ($booked[$d] ?? 0) + (int) ($r['guests'] ?? 0);
}

/* Turn seats left into a mark. Days with no bookings are not listed (the calendar treats them as O). */
$marks = [];
if ($seats > 0) {
    foreach ($booked as $d => $n) {
        $left = $seats - $n;
        $marks[$d] = $left <= 0 ? 'X' : ($left <= $few ? '△' : 'O');
    }
}

echo json_encode((object) $marks, JSON_UNESCAPED_UNICODE);
