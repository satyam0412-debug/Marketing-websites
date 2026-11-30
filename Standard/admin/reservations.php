<?php
declare(strict_types=1);

/*
 * Reservations screen for the owner (same login as the rest of the admin).
 * Lists the requests saved by reserve.php and lets the owner mark each one
 * Pending, Confirmed or Cancelled, or delete it. These changes do NOT count
 * toward the monthly site-update limit, because save.php is not involved.
 */

require __DIR__ . '/auth.php';
require __DIR__ . '/mailer.php';
date_default_timezone_set('Asia/Tokyo');

if (empty($_SESSION['ok'])) {
    header('Location: index.php');
    exit;
}

const RESV_FILE = DATA . '/reservations.json';
const VIEWS = ['upcoming', 'pending', 'past', 'cancelled', 'all'];
const STATUSES = ['pending', 'confirmed', 'cancelled'];

function resv_load(): array
{
    $raw = @file_get_contents(RESV_FILE);
    $list = $raw ? json_decode($raw, true) : [];
    return is_array($list) ? $list : [];
}

function resv_update(callable $change): bool
{
    $fh = @fopen(RESV_FILE, 'c+');
    if (!$fh) {
        return false;
    }
    flock($fh, LOCK_EX);
    $list = json_decode((string) stream_get_contents($fh), true);
    $list = $change(is_array($list) ? $list : []);
    ftruncate($fh, 0);
    rewind($fh);
    $json = json_encode($list, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    $ok = $json !== false && fwrite($fh, $json) !== false;
    fflush($fh);
    flock($fh, LOCK_UN);
    fclose($fh);
    return $ok;
}

function action_form(string $id, string $view, string $do, string $label, string $class = 'btn small'): string
{
    return '<form method="post" class="inline">'
        . '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">'
        . '<input type="hidden" name="view" value="' . e($view) . '">'
        . '<input type="hidden" name="id" value="' . e($id) . '">'
        . '<button type="submit" name="do" value="' . e($do) . '" class="' . e($class) . '">' . e($label) . '</button>'
        . '</form>';
}

$viewIn = (string) ($_POST['view'] ?? $_GET['view'] ?? '');
$view = in_array($viewIn, VIEWS, true) ? $viewIn : 'upcoming';

/* ---------- change a status / delete, then reload the page ---------- */
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    if (!hash_equals(csrf_token(), (string) ($_POST['csrf'] ?? ''))) {
        http_response_code(419);
        exit('Invalid request. Reload the page and try again.');
    }

    $id = (string) ($_POST['id'] ?? '');
    $do = (string) ($_POST['do'] ?? '');
    $msg = '';

    if (preg_match('/^R\d{6}-[0-9A-F]{4}$/', $id) === 1) {
        if (in_array($do, STATUSES, true)) {
            $target = null;
            $before = '';
            $saved = resv_update(static function (array $list) use ($id, $do, &$target, &$before): array {
                foreach ($list as $i => $r) {
                    if (($r['id'] ?? '') === $id) {
                        $before = (string) ($r['status'] ?? '');
                        $list[$i]['status'] = $do;
                        $list[$i]['updated'] = date('c');
                        $target = $list[$i];
                    }
                }
                return $list;
            });
            $msg = $saved ? $do : '';

            /* Tell the customer when the owner confirms or cancels (not when reopening). */
            if ($saved && is_array($target) && $before !== $do && ($do === 'confirmed' || $do === 'cancelled')) {
                @set_time_limit(60);
                $mailResult = mh_notify_customer($target, $do);
                if ($mailResult !== 'off') {
                    $msg = $do . '-' . $mailResult;
                }
            }
        } elseif ($do === 'delete') {
            $saved = resv_update(static fn (array $list): array => array_values(
                array_filter($list, static fn ($r): bool => ($r['id'] ?? '') !== $id)
            ));
            $msg = $saved ? 'deleted' : '';
        }
    }

    header('Location: reservations.php?view=' . $view . ($msg !== '' ? '&msg=' . $msg : ''));
    exit;
}

/* ---------- work out what to show ---------- */
$list = resv_load();
$today = date('Y-m-d');
$tomorrow = date('Y-m-d', strtotime('+1 day'));

$filters = [
    'upcoming'  => static fn (array $r): bool => ($r['status'] ?? '') !== 'cancelled' && ($r['date'] ?? '') >= $today,
    'pending'   => static fn (array $r): bool => ($r['status'] ?? '') === 'pending',
    'past'      => static fn (array $r): bool => ($r['status'] ?? '') !== 'cancelled' && ($r['date'] ?? '') < $today,
    'cancelled' => static fn (array $r): bool => ($r['status'] ?? '') === 'cancelled',
    'all'       => static fn (array $r): bool => true,
];
$tabLabels = ['upcoming' => 'Upcoming', 'pending' => 'Pending', 'past' => 'Past', 'cancelled' => 'Cancelled', 'all' => 'All'];

$counts = [];
foreach ($filters as $key => $filter) {
    $counts[$key] = count(array_filter($list, $filter));
}

$shown = array_values(array_filter($list, $filters[$view]));
if ($view === 'upcoming' || $view === 'pending') {
    usort($shown, static fn (array $a, array $b): int => strcmp(
        ($a['date'] ?? '') . ' ' . ($a['time'] ?? ''),
        ($b['date'] ?? '') . ' ' . ($b['time'] ?? '')
    ));
} else {
    usort($shown, static fn (array $a, array $b): int => strcmp((string) ($b['created'] ?? ''), (string) ($a['created'] ?? '')));
}

$messages = [
    'pending'          => 'Moved back to pending.',
    'confirmed'        => 'Reservation confirmed.',
    'confirmed-sent'   => 'Reservation confirmed. The customer was emailed.',
    'confirmed-failed' => 'Reservation confirmed, but the email to the customer could not be sent. Use Test email to check the settings.',
    'cancelled'        => 'Reservation cancelled.',
    'cancelled-sent'   => 'Reservation cancelled. The customer was emailed.',
    'cancelled-failed' => 'Reservation cancelled, but the email to the customer could not be sent. Use Test email to check the settings.',
    'deleted'          => 'Reservation deleted.',
];
$msgKey = (string) ($_GET['msg'] ?? '');
$flash = $messages[$msgKey] ?? '';
$flashClass = str_ends_with($msgKey, '-failed') ? 'error' : 'ok';

$langNames = ['en' => 'English', 'ja' => '日本語', 'ne' => 'नेपाली', 'ko' => '한국어', 'vi' => 'Tiếng Việt', 'zh' => '中文'];
$emptyText = [
    'upcoming'  => 'No upcoming reservations yet.',
    'pending'   => 'Nothing waiting for an answer.',
    'past'      => 'No past reservations.',
    'cancelled' => 'No cancelled reservations.',
    'all'       => 'No reservation requests yet.',
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>Reservations | Admin</title>
    <link rel="icon" href="data:image/svg+xml,%3Csvg xmlns=%27http://www.w3.org/2000/svg%27 viewBox=%270 0 64 64%27%3E%3Ccircle cx=%2732%27 cy=%2732%27 r=%2730%27 fill=%27%23E8A317%27/%3E%3Ctext x=%2732%27 y=%2744%27 font-size=%2734%27 font-family=%27Georgia,serif%27 font-weight=%27700%27 text-anchor=%27middle%27 fill=%27%236B1E2E%27%3EM%3C/text%3E%3C/svg%3E">
    <link rel="stylesheet" href="admin.css">
    <link rel="stylesheet" href="reservations.css">
</head>
<body>
    <header class="bar">
        <h1>Reservations</h1>
        <p id="status" role="status" aria-live="polite" class="<?= e($flashClass) ?>"><?= e($flash) ?></p>
        <a class="btn" href="mail-test.php">Test email</a>
        <a class="btn" href="index.php">Back to admin</a>
        <form method="post" action="index.php" class="inline">
            <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
            <button type="submit" name="logout" value="1" class="btn">Log out</button>
        </form>
    </header>

    <main class="wrap">
        <nav class="rs-tabs" aria-label="Filter reservations">
            <?php foreach ($tabLabels as $key => $label): ?>
                <a class="rs-tab<?= $key === 'pending' && $counts['pending'] > 0 ? ' rs-alert' : '' ?>"
                   href="reservations.php?view=<?= e($key) ?>"<?= $key === $view ? ' aria-current="page"' : '' ?>>
                    <?= e($label) ?> <span class="rs-count"><?= (int) $counts[$key] ?></span>
                </a>
            <?php endforeach; ?>
        </nav>

        <?php if ($shown === []): ?>
            <p class="rs-empty"><?= e($emptyText[$view]) ?></p>
        <?php else: ?>
            <div class="rs-list">
                <?php foreach ($shown as $r):
                    $id = (string) ($r['id'] ?? '');
                    $status = in_array($r['status'] ?? '', STATUSES, true) ? (string) $r['status'] : 'pending';
                    $date = (string) ($r['date'] ?? '');
                    $guests = (int) ($r['guests'] ?? 0);
                    $phone = (string) ($r['phone'] ?? '');
                    $email = (string) ($r['email'] ?? '');
                    $notes = (string) ($r['notes'] ?? '');
                    $lang = (string) ($r['lang'] ?? 'en');
                    $created = isset($r['created']) ? strtotime((string) $r['created']) : false;
                    $dateTs = strtotime($date);
                    $when = $dateTs !== false ? date('D j M Y', $dateTs) : $date;
                    $chip = $date === $today ? 'Today' : ($date === $tomorrow ? 'Tomorrow' : '');
                    ?>
                    <article class="rs-card rs-<?= e($status) ?>">
                        <div class="rs-head">
                            <span class="rs-when"><?= e($when) ?> &middot; <?= e((string) ($r['time'] ?? '')) ?></span>
                            <?php if ($chip !== ''): ?><span class="rs-chip"><?= e($chip) ?></span><?php endif; ?>
                            <span class="rs-guests"><?= $guests ?> <?= $guests === 1 ? 'guest' : 'guests' ?></span>
                            <span class="rs-status rs-status-<?= e($status) ?>"><?= e(ucfirst($status)) ?></span>
                        </div>

                        <dl class="rs-body">
                            <div><dt>Name</dt><dd><?= e((string) ($r['name'] ?? '')) ?></dd></div>
                            <div><dt>Phone</dt><dd><a href="tel:<?= e((string) preg_replace('/[^\d+]/', '', $phone)) ?>"><?= e($phone) ?></a></dd></div>
                            <div><dt>Email</dt><dd><a href="mailto:<?= e($email) ?>"><?= e($email) ?></a></dd></div>
                            <div><dt>Customer language</dt><dd><?= e($langNames[$lang] ?? $lang) ?></dd></div>
                            <?php if ($notes !== ''): ?>
                                <div class="rs-notes-box"><dt>Allergies / requests</dt><dd class="rs-notes"><?= e($notes) ?></dd></div>
                            <?php endif; ?>
                        </dl>

                        <div class="rs-foot">
                            <span class="rs-meta">
                                <?= e($id) ?><?= $created !== false ? ' &middot; received ' . e(date('j M, H:i', $created)) : '' ?>
                            </span>
                            <div class="rs-actions">
                                <?php if ($status === 'pending'): ?>
                                    <?= action_form($id, $view, 'confirmed', 'Confirm', 'btn small primary') ?>
                                    <?= action_form($id, $view, 'cancelled', 'Cancel', 'btn small danger') ?>
                                <?php elseif ($status === 'confirmed'): ?>
                                    <?= action_form($id, $view, 'cancelled', 'Cancel', 'btn small danger') ?>
                                    <?= action_form($id, $view, 'pending', 'Back to pending') ?>
                                <?php else: ?>
                                    <?= action_form($id, $view, 'pending', 'Reopen') ?>
                                <?php endif; ?>

                                <?php if ($status === 'cancelled' || $date < $today): ?>
                                    <details class="rs-del">
                                        <summary class="btn small danger">Delete</summary>
                                        <div class="rs-del-box">
                                            <span>Delete this request for good?</span>
                                            <?= action_form($id, $view, 'delete', 'Yes, delete', 'btn small danger') ?>
                                        </div>
                                    </details>
                                <?php endif; ?>
                            </div>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </main>
</body>
</html>
