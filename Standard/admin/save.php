<?php
declare(strict_types=1);

require __DIR__ . '/auth.php';
require_api();

const LANG_CODES = ['en', 'ja', 'ne', 'ko', 'vi', 'zh'];
const TIME_RE = '/^([01]\d|2[0-3]):[0-5]\d$/';

function clean_text(mixed $value, int $max): string
{
    $text = is_string($value) ? trim($value) : '';
    $text = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $text) ?? '';
    return mb_substr($text, 0, $max);
}

function clean_lang(mixed $value, int $max): array
{
    $value = is_array($value) ? $value : [];
    $out = [];
    foreach (LANG_CODES as $code) {
        $out[$code] = clean_text($value[$code] ?? '', $max);
    }
    return $out;
}

function lang_empty(array $value): bool
{
    return implode('', $value) === '';
}

function clean_url(mixed $value, string $label): string
{
    $url = clean_text($value, 300);
    if ($url === '') {
        return '';
    }
    if (!preg_match('#^https?://#i', $url) || !filter_var($url, FILTER_VALIDATE_URL)) {
        fail("{$label} link must start with https://");
    }
    return $url;
}

function clean_image(mixed $value): string
{
    $path = is_string($value) ? $value : '';
    if (preg_match('#^assets/(?:menu|gallery)/[A-Za-z0-9._-]{1,80}\.(?:jpe?g|png|webp)$#i', $path) && !str_contains($path, '..')) {
        return $path;
    }
    return '';
}

function js_literal(array $data): string
{
    return json_encode(
        $data,
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT
        | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR
    );
}

function publish(string $path, string $content): void
{
    if (is_file($path)) {
        @copy($path, DATA . '/' . basename($path) . '.bak');
    }
    $tmp = $path . '.new';
    $ok = file_put_contents($tmp, $content, LOCK_EX) !== false && rename($tmp, $path);
    if (!$ok) {
        @unlink($tmp);
        $ok = file_put_contents($path, $content, LOCK_EX) !== false;
    }
    if (!$ok) {
        fail('Could not write ' . basename($path) . '. Check file permissions.', 500);
    }
}

$input = json_decode((string) file_get_contents('php://input'), true, 32);

if (!is_array($input) || !is_array($input['site'] ?? null) || !is_array($input['menu']['categories'] ?? null)) {
    fail('Invalid data.', 400);
}

$rawSite = $input['site'];
$site = [
    'phone'     => clean_text($rawSite['phone'] ?? '', 40),
    'email'     => clean_text($rawSite['email'] ?? '', 120),
    'instagram' => clean_url($rawSite['instagram'] ?? '', 'Instagram'),
    'line'      => clean_url($rawSite['line'] ?? '', 'LINE'),
    'facebook'  => clean_url($rawSite['facebook'] ?? '', 'Facebook'),
    'address'   => clean_text($rawSite['address'] ?? '', 300),
    'name'      => clean_text($rawSite['name'] ?? '', 80),
    'reservation' => clean_url($rawSite['reservation'] ?? '', 'Reservation'),
    'mapEmbed'  => clean_url($rawSite['mapEmbed'] ?? '', 'Google Maps'),
    'siteUrl'   => clean_url($rawSite['siteUrl'] ?? '', 'Website'),
    'analyticsId' => clean_text($rawSite['analyticsId'] ?? '', 20),
];
if ($site['analyticsId'] !== '' && !preg_match('/^G-[A-Z0-9]{4,16}$/', $site['analyticsId'])) {
    fail('Google Analytics ID looks like G-XXXXXXXXXX.');
}
foreach (['heroImage', 'heroVideo'] as $heroKey) {
    $heroVal = clean_text($rawSite[$heroKey] ?? '', 200);
    if ($heroVal !== '' && !preg_match('#^(?:https://[^\s"\'<>]+|assets/[A-Za-z0-9._/-]+\.(?:jpe?g|png|webp|mp4|webm))$#i', $heroVal)) {
        fail('Hero photo/video must be a file inside assets/ or an https:// link.');
    }
    $site[$heroKey] = $heroVal;
}
$site['gallery'] = [];
foreach (array_slice(is_array($rawSite['gallery'] ?? null) ? array_values($rawSite['gallery']) : [], 0, 24) as $photo) {
    $src = clean_image(is_array($photo) ? ($photo['src'] ?? '') : '');
    if ($src !== '') {
        $site['gallery'][] = ['src' => $src];
    }
}
if ($site['email'] !== '' && !filter_var($site['email'], FILTER_VALIDATE_EMAIL)) {
    fail('Email address is not valid.');
}

$rawHours = is_array($rawSite['hours'] ?? null) ? $rawSite['hours'] : [];
$rawDays = is_array($rawHours['days'] ?? null) ? array_values($rawHours['days']) : [];
$days = [];
for ($i = 0; $i < 7; $i++) {
    $d = is_array($rawDays[$i] ?? null) ? $rawDays[$i] : [];
    $open = !empty($d['open']);
    $from = is_string($d['from'] ?? null) ? $d['from'] : '';
    $to = is_string($d['to'] ?? null) ? $d['to'] : '';
    $timesOk = preg_match(TIME_RE, $from) === 1 && preg_match(TIME_RE, $to) === 1;
    if ($open && !$timesOk) {
        fail('Enter an opening and a closing time for every open day.');
    }
    $days[] = ['open' => $open, 'from' => $timesOk ? $from : '11:00', 'to' => $timesOk ? $to : '22:00'];
}
$site['hours'] = ['days' => $days, 'notice' => clean_lang($rawHours['notice'] ?? [], 300)];

$rawCategories = array_slice(array_values($input['menu']['categories']), 0, 30);
if ($rawCategories === []) {
    fail('The menu needs at least one category.');
}

$categories = [];
$usedIds = [];

foreach ($rawCategories as $index => $cat) {
    if (!is_array($cat)) {
        continue;
    }

    $isCourse = ($cat['type'] ?? '') === 'course';
    $id = (is_string($cat['id'] ?? null) && preg_match('/^[a-z0-9-]{1,40}$/', $cat['id'])) ? $cat['id'] : 'cat-' . ($index + 1);
    if (isset($usedIds[$id])) {
        $id = 'cat-' . ($index + 1) . '-' . bin2hex(random_bytes(2));
    }
    $usedIds[$id] = true;

    $name = clean_lang($cat['name'] ?? [], 100);
    if (lang_empty($name)) {
        fail('Every category needs a name.');
    }

    $items = [];
    $rawItems = is_array($cat['items'] ?? null) ? array_slice(array_values($cat['items']), 0, 100) : [];

    foreach ($rawItems as $item) {
        if (!is_array($item)) {
            continue;
        }

        $itemName = clean_lang($item['name'] ?? [], 120);
        if (lang_empty($itemName)) {
            fail('Every item needs a name.');
        }

        $price = filter_var($item['price'] ?? 0, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 1000000]]);
        if ($price === false) {
            fail('Price must be a whole number of yen.');
        }

        $row = ['name' => $itemName, 'price' => $price];

        if ($isCourse) {
            if (!empty($item['featured'])) {
                $row['featured'] = true;
            }
            $note = clean_lang($item['note'] ?? [], 120);
            if (!lang_empty($note)) {
                $row['note'] = $note;
            }
            $includes = [];
            foreach (LANG_CODES as $code) {
                $lines = $item['includes'][$code] ?? [];
                $lines = is_array($lines) ? array_slice(array_values($lines), 0, 20) : [];
                $lines = array_map(static fn ($line) => clean_text($line, 150), $lines);
                $includes[$code] = array_values(array_filter($lines, static fn ($line) => $line !== ''));
            }
            $row['includes'] = $includes;
        } else {
            $desc = clean_lang($item['desc'] ?? [], 400);
            if (!lang_empty($desc)) {
                $row['desc'] = $desc;
            }
            $tags = is_array($item['tags'] ?? null) ? array_filter($item['tags'], 'is_string') : [];
            $row['tags'] = array_values(array_intersect(['veg', 'spicy'], $tags));
            $row['image'] = clean_image($item['image'] ?? '');
        }

        $items[] = $row;
    }

    $categories[] = ($isCourse ? ['id' => $id, 'type' => 'course'] : ['id' => $id]) + ['name' => $name, 'items' => $items];
}

// Plan limit: how many times per month the site can be updated (0 = no limit).
$limit = (int) ($config['monthly_update_limit'] ?? 0);
$month = date('Y-m');
$counts = json_decode((string) @file_get_contents(DATA . '/updates.json'), true);
$counts = is_array($counts) ? $counts : [];
$used = (int) ($counts[$month] ?? 0);
if ($limit > 0 && $used >= $limit) {
    fail("The monthly update limit ({$limit}) has been reached. It resets next month.", 403);
}

$notice = "/* Generated by the admin panel. Edit it at /admin/ instead of by hand. */\n";

try {
    publish(ROOT . '/menu-data.js', $notice . 'window.MENU_DATA = ' . js_literal(['categories' => $categories]) . ";\n");
    publish(ROOT . '/site-config.js', $notice . 'window.SITE_CONFIG = ' . js_literal($site) . ";\n");
} catch (JsonException) {
    fail('Could not encode the data.', 500);
}

$counts = [$month => $used + 1];
@file_put_contents(DATA . '/updates.json', json_encode($counts), LOCK_EX);

$keep = [];
foreach ($site['gallery'] as $photo) {
    $keep[basename($photo['src'])] = true;
}
foreach ($categories as $category) {
    foreach ($category['items'] as $row) {
        if (!empty($row['image'])) {
            $keep[basename($row['image'])] = true;
        }
    }
}
foreach (array_merge(glob(ROOT . '/assets/menu/m-*') ?: [], glob(ROOT . '/assets/gallery/g-*') ?: []) as $file) {
    $base = basename($file);
    if (preg_match('/^[mg]-[a-f0-9]{16}\.(?:jpg|png|webp)$/', $base) && !isset($keep[$base]) && filemtime($file) < time() - 3600) {
        @unlink($file);
    }
}

json_out(['ok' => true, 'remaining' => $limit > 0 ? max(0, $limit - $used - 1) : null]);
