<?php
declare(strict_types=1);

/*
 * Job applications screen for the owner (same login as the rest of the admin).
 * Lists the applications saved by apply.php and lets the owner mark each one
 * New or Contacted, or delete it. These changes do NOT count toward the
 * monthly site-update limit, because save.php is not involved.
 */

require __DIR__ . '/auth.php';
date_default_timezone_set('Asia/Tokyo');

if (empty($_SESSION['ok'])) {
    header('Location: index.php');
    exit;
}

const APPL_FILE = DATA . '/applications.json';
const VIEWS = ['new', 'contacted', 'all'];
const STATUSES = ['new', 'contacted'];

function appl_load(): array
{
    $raw = @file_get_contents(APPL_FILE);
    $list = $raw ? json_decode($raw, true) : [];
    return is_array($list) ? $list : [];
}

function appl_update(callable $change): bool
{
    $fh = @fopen(APPL_FILE, 'c+');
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
$view = in_array($viewIn, VIEWS, true) ? $viewIn : 'new';

/* ---------- change a status / delete, then reload the page ---------- */
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    if (!hash_equals(csrf_token(), (string) ($_POST['csrf'] ?? ''))) {
        http_response_code(419);
        exit('Invalid request. Reload the page and try again.');
    }

    $id = (string) ($_POST['id'] ?? '');
    $do = (string) ($_POST['do'] ?? '');
    $msg = '';

    if (preg_match('/^A\d{6}-[0-9A-F]{4}$/', $id) === 1) {
        if (in_array($do, STATUSES, true)) {
            $saved = appl_update(static function (array $list) use ($id, $do): array {
                foreach ($list as $i => $r) {
                    if (($r['id'] ?? '') === $id) {
                        $list[$i]['status'] = $do;
                        $list[$i]['updated'] = date('c');
                    }
                }
                return $list;
            });
            $msg = $saved ? $do : '';
        } elseif ($do === 'delete') {
            $saved = appl_update(static fn (array $list): array => array_values(
                array_filter($list, static fn ($r): bool => ($r['id'] ?? '') !== $id)
            ));
            $msg = $saved ? 'deleted' : '';
        }
    }

    header('Location: applications.php?view=' . $view . ($msg !== '' ? '&msg=' . $msg : ''));
    exit;
}

/* ---------- work out what to show ---------- */
$list = appl_load();

$filters = [
    'new'       => static fn (array $r): bool => ($r['status'] ?? 'new') === 'new',
    'contacted' => static fn (array $r): bool => ($r['status'] ?? '') === 'contacted',
    'all'       => static fn (array $r): bool => true,
];
$tabLabels = ['new' => 'New', 'contacted' => 'Contacted', 'all' => 'All'];

$counts = [];
foreach ($filters as $key => $filter) {
    $counts[$key] = count(array_filter($list, $filter));
}

$shown = array_values(array_filter($list, $filters[$view]));
usort($shown, static fn (array $a, array $b): int => strcmp((string) ($b['created'] ?? ''), (string) ($a['created'] ?? '')));

$messages = [
    'new'       => 'Moved back to New.',
    'contacted' => 'Marked as contacted.',
    'deleted'   => 'Application deleted.',
];
$flash = $messages[(string) ($_GET['msg'] ?? '')] ?? '';

$positionNames = ['kitchen' => 'Kitchen staff', 'hall' => 'Hall staff', 'any' => 'Either / not sure'];
$langNames = ['en' => 'English', 'ja' => '日本語', 'ne' => 'नेपाली', 'ko' => '한국어', 'vi' => 'Tiếng Việt', 'zh' => '中文'];
$emptyText = [
    'new'       => 'No new applications.',
    'contacted' => 'Nobody marked as contacted yet.',
    'all'       => 'No applications yet.',
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>Applications | Admin</title>
    <link rel="icon" href="data:image/svg+xml,%3Csvg xmlns=%27http://www.w3.org/2000/svg%27 viewBox=%270 0 64 64%27%3E%3Ccircle cx=%2732%27 cy=%2732%27 r=%2730%27 fill=%27%23E8A317%27/%3E%3Ctext x=%2732%27 y=%2744%27 font-size=%2734%27 font-family=%27Georgia,serif%27 font-weight=%27700%27 text-anchor=%27middle%27 fill=%27%236B1E2E%27%3EM%3C/text%3E%3C/svg%3E">
    <link rel="stylesheet" href="admin.css">
    <link rel="stylesheet" href="reservations.css">
</head>
<body>
    <header class="bar">
        <h1>Applications</h1>
        <p id="status" role="status" aria-live="polite" class="ok"><?= e($flash) ?></p>
        <a class="btn" href="index.php">Back to admin</a>
        <form method="post" action="index.php" class="inline">
            <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
            <button type="submit" name="logout" value="1" class="btn">Log out</button>
        </form>
    </header>

    <main class="wrap">
        <nav class="rs-tabs" aria-label="Filter applications">
            <?php foreach ($tabLabels as $key => $label): ?>
                <a class="rs-tab<?= $key === 'new' && $counts['new'] > 0 ? ' rs-alert' : '' ?>"
                   href="applications.php?view=<?= e($key) ?>"<?= $key === $view ? ' aria-current="page"' : '' ?>>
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
                    $status = in_array($r['status'] ?? '', STATUSES, true) ? (string) $r['status'] : 'new';
                    $css = $status === 'new' ? 'pending' : 'confirmed';   // reuse the amber / green card styles
                    $phone = (string) ($r['phone'] ?? '');
                    $email = (string) ($r['email'] ?? '');
                    $message = (string) ($r['message'] ?? '');
                    $lang = (string) ($r['lang'] ?? 'en');
                    $position = (string) ($r['position'] ?? '');
                    $created = isset($r['created']) ? strtotime((string) $r['created']) : false;
                    ?>
                    <article class="rs-card rs-<?= e($css) ?>">
                        <div class="rs-head">
                            <span class="rs-when"><?= e((string) ($r['name'] ?? '')) ?></span>
                            <span class="rs-guests"><?= (int) ($r['age'] ?? 0) ?> years old</span>
                            <span class="rs-chip"><?= e($positionNames[$position] ?? $position) ?></span>
                            <span class="rs-status rs-status-<?= e($css) ?>"><?= e(ucfirst($status)) ?></span>
                        </div>

                        <dl class="rs-body">
                            <div><dt>Phone</dt><dd><a href="tel:<?= e((string) preg_replace('/[^\d+]/', '', $phone)) ?>"><?= e($phone) ?></a></dd></div>
                            <div><dt>Email</dt><dd><a href="mailto:<?= e($email) ?>"><?= e($email) ?></a></dd></div>
                            <div><dt>Language</dt><dd><?= e($langNames[$lang] ?? $lang) ?></dd></div>
                            <?php if ($message !== ''): ?>
                                <div class="rs-notes-box"><dt>Message</dt><dd class="rs-notes"><?= e($message) ?></dd></div>
                            <?php endif; ?>
                        </dl>

                        <div class="rs-foot">
                            <span class="rs-meta">
                                <?= e($id) ?><?= $created !== false ? ' &middot; received ' . e(date('j M, H:i', $created)) : '' ?>
                            </span>
                            <div class="rs-actions">
                                <?php if ($status === 'new'): ?>
                                    <?= action_form($id, $view, 'contacted', 'Mark as contacted', 'btn small primary') ?>
                                <?php else: ?>
                                    <?= action_form($id, $view, 'new', 'Back to new') ?>
                                <?php endif; ?>

                                <details class="rs-del">
                                    <summary class="btn small danger">Delete</summary>
                                    <div class="rs-del-box">
                                        <span>Delete this application for good?</span>
                                        <?= action_form($id, $view, 'delete', 'Yes, delete', 'btn small danger') ?>
                                    </div>
                                </details>
                            </div>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </main>
</body>
</html>
