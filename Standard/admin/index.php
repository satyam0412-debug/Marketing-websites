<?php
declare(strict_types=1);

require __DIR__ . '/auth.php';

$error = '';

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    if (!hash_equals(csrf_token(), (string) ($_POST['csrf'] ?? ''))) {
        http_response_code(419);
        exit('Invalid request. Reload the page and try again.');
    }

    if (isset($_POST['logout'])) {
        $_SESSION = [];
        session_destroy();
        header('Location: index.php');
        exit;
    }

    $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';

    if (login_blocked($ip)) {
        $error = 'Too many attempts. Try again in 15 minutes.';
    } elseif (password_ok((string) ($_POST['password'] ?? ''), (string) ($config['password'] ?? $config['password_hash'] ?? ''))) {
        login_clear($ip);
        session_regenerate_id(true);
        unset($_SESSION['csrf']);
        $_SESSION['ok'] = true;
        header('Location: index.php');
        exit;
    } else {
        login_failed($ip);
        $error = 'Wrong password.';
    }
}

$authed = !empty($_SESSION['ok']);

$pending = 0;
if ($authed) {
    $saved = json_decode((string) @file_get_contents(DATA . '/reservations.json'), true);
    foreach (is_array($saved) ? $saved : [] as $row) {
        if (($row['status'] ?? '') === 'pending') {
            $pending++;
        }
    }
}
$newApps = 0;
if ($authed) {
    $apps = json_decode((string) @file_get_contents(DATA . '/applications.json'), true);
    foreach (is_array($apps) ? $apps : [] as $row) {
        if (($row['status'] ?? '') === 'new') {
            $newApps++;
        }
    }
}
$version = static fn (string $file): int => (int) @filemtime(ROOT . '/' . $file);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <?php if ($authed): ?>
        <meta name="csrf" content="<?= e(csrf_token()) ?>">
    <?php endif; ?>
    <title>Admin</title>
    <link rel="icon" href="data:image/svg+xml,%3Csvg xmlns=%27http://www.w3.org/2000/svg%27 viewBox=%270 0 64 64%27%3E%3Ccircle cx=%2732%27 cy=%2732%27 r=%2730%27 fill=%27%23E8A317%27/%3E%3Ctext x=%2732%27 y=%2744%27 font-size=%2734%27 font-family=%27Georgia,serif%27 font-weight=%27700%27 text-anchor=%27middle%27 fill=%27%236B1E2E%27%3EM%3C/text%3E%3C/svg%3E">
    <link rel="stylesheet" href="admin.css">
</head>
<body>
<?php if (!$authed): ?>
    <main class="login">
        <h1>Admin login</h1>
        <?php if ($error !== ''): ?>
            <p class="alert" role="alert"><?= e($error) ?></p>
        <?php endif; ?>
        <form method="post">
            <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
            <div class="field">
                <label for="password">Password</label>
                <input type="password" id="password" name="password" required autocomplete="current-password" autofocus>
            </div>
            <button type="submit" class="btn primary block">Log in</button>
        </form>
    </main>
<?php else: ?>
    <header class="bar">
        <h1>Site admin</h1>
        <p id="status" role="status" aria-live="polite"></p>
        <a class="btn" href="reservations.php">Reservations<?php if ($pending > 0): ?> <span class="badge"><?= $pending ?></span><?php endif; ?></a>
        <a class="btn" href="applications.php">Applications<?php if ($newApps > 0): ?> <span class="badge"><?= $newApps ?></span><?php endif; ?></a>
        <a class="btn" href="../" target="_blank" rel="noopener">View site</a>
        <button type="button" id="save" class="btn primary">Save changes</button>
        <form method="post" class="inline">
            <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
            <button type="submit" name="logout" value="1" class="btn">Log out</button>
        </form>
    </header>

    <main class="wrap">
        <section aria-labelledby="shop-title">
            <h2 id="shop-title">Shop details</h2>
            <div id="shop" class="grid"></div>
        </section>

        <section aria-labelledby="hours-title">
            <h2 id="hours-title">Opening hours</h2>
            <div id="hours" class="card-box"></div>
        </section>

        <section aria-labelledby="gallery-title">
            <h2 id="gallery-title">Photo gallery</h2>
            <div id="gallery-admin"></div>
        </section>

        <section aria-labelledby="menu-title">
            <h2 id="menu-title">Menu</h2>
            <div id="menu"></div>
            <div class="actions">
                <button type="button" id="add-category" class="btn">+ Add category</button>
                <button type="button" id="add-course" class="btn">+ Add course category</button>
            </div>
        </section>
    </main>

    <script src="../site-config.js?v=<?= $version('site-config.js') ?>"></script>
    <script src="../menu-data.js?v=<?= $version('menu-data.js') ?>"></script>
    <script src="admin.js" defer></script>
<?php endif; ?>
</body>
</html>
