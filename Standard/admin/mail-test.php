<?php
declare(strict_types=1);

/* Owner-only page: sends one test email so you can see whether the email settings work. */

require __DIR__ . '/auth.php';
require __DIR__ . '/mailer.php';

if (empty($_SESSION['ok'])) {
    header('Location: index.php');
    exit;
}

$cfg = mh_cfg();
$method = (($cfg['method'] ?? 'smtp') === 'mail') ? 'mail' : 'smtp';
$to = (string) ($cfg['notify_to'] ?? '');
$sent = null;
$error = '';

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    if (!hash_equals(csrf_token(), (string) ($_POST['csrf'] ?? ''))) {
        http_response_code(419);
        exit('Invalid request. Reload the page and try again.');
    }
    @set_time_limit(60);
    $sent = mh_send($to, 'Test email from your website', "This is a test email from the reservation system.\nMethod used: " . $method . "\n\nIf you can read this, email sending works.");
    $error = mh_last_error();
}

$smtp = is_array($cfg['smtp'] ?? null) ? $cfg['smtp'] : [];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>Test email | Admin</title>
    <link rel="stylesheet" href="admin.css">
    <link rel="stylesheet" href="reservations.css">
</head>
<body>
    <header class="bar">
        <h1>Test email</h1>
        <p id="status" role="status" aria-live="polite" class="<?= $sent === true ? 'ok' : ($sent === false ? 'error' : '') ?>">
            <?= $sent === true ? 'Test email sent.' : ($sent === false ? 'Sending failed.' : '') ?>
        </p>
        <a class="btn" href="reservations.php">Back to reservations</a>
    </header>

    <main class="wrap">
        <section class="card-box">
            <h2>Current settings</h2>
            <dl class="rs-body">
                <div><dt>Method</dt><dd><?= e($method) ?> <span class="hint">(change it in admin/mail-config.php)</span></dd></div>
                <div><dt>Test goes to</dt><dd><?= e($to) ?></dd></div>
                <div><dt>Sent from</dt><dd><?= e((string) ($cfg['from_email'] ?? '')) ?></dd></div>
                <?php if ($method === 'smtp'): ?>
                    <div><dt>SMTP server</dt><dd><?= e((string) ($smtp['host'] ?? '')) ?>:<?= (int) ($smtp['port'] ?? 0) ?> (<?= e((string) ($smtp['secure'] ?? '')) ?>)</dd></div>
                    <div><dt>SMTP password</dt><dd><?= ((string) ($smtp['password'] ?? '')) !== '' ? 'set' : 'NOT set yet' ?></dd></div>
                <?php endif; ?>
            </dl>

            <form method="post" class="actions">
                <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                <button type="submit" class="btn primary">Send test email</button>
            </form>

            <?php if ($sent === true): ?>
                <p class="hint">Sent to <?= e($to) ?>. Check the inbox, and the spam folder too.</p>
            <?php elseif ($sent === false): ?>
                <p class="alert" role="alert"><?= e($error !== '' ? $error : 'Unknown error.') ?></p>
            <?php endif; ?>
        </section>
    </main>
</body>
</html>
