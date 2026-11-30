<?php
declare(strict_types=1);

/*
 * Sends the reservation emails.
 * Which method is used (PHP mail() or SMTP) is decided in admin/mail-config.php, so nothing here needs editing.
 * Used by reserve.php (new request) and admin/reservations.php (confirm / cancel).
 * A failed email is written to admin/data/mail.log and never stops a booking.
 */

function mh_cfg(): array
{
    static $cfg = null;
    if ($cfg === null) {
        $file = __DIR__ . '/mail-config.php';
        $loaded = is_file($file) ? require $file : [];
        $cfg = is_array($loaded) ? $loaded : [];
    }
    return $cfg;
}

function mh_last_error(?string $set = null): string
{
    static $err = '';
    if ($set !== null) {
        $err = $set;
    }
    return $err;
}

function mh_log(string $line): void
{
    $dir = __DIR__ . '/data';
    if (is_dir($dir)) {
        @file_put_contents($dir . '/mail.log', date('c') . ' ' . $line . "\n", FILE_APPEND | LOCK_EX);
    }
}

function mh_line(string $s): string
{
    return trim((string) preg_replace('/[\r\n]+/', ' ', $s));
}

/* Subject / sender name: plain if ASCII, otherwise UTF-8 encoded in short pieces. */
function mh_subject(string $s): string
{
    $s = mh_line($s);
    if (preg_match('/^[\x20-\x7E]*$/', $s) === 1) {
        return $s;
    }
    $chars = preg_split('//u', $s, -1, PREG_SPLIT_NO_EMPTY) ?: [$s];
    $words = [];
    $chunk = '';
    foreach ($chars as $c) {
        if (strlen($chunk . $c) > 36) {
            $words[] = $chunk;
            $chunk = '';
        }
        $chunk .= $c;
    }
    if ($chunk !== '') {
        $words[] = $chunk;
    }
    return implode("\r\n ", array_map(static fn (string $w): string => '=?UTF-8?B?' . base64_encode($w) . '?=', $words));
}

function mh_display_name(string $name): string
{
    $name = mh_line($name);
    if ($name === '') {
        return '';
    }
    if (preg_match('/^[\x20-\x7E]*$/', $name) === 1) {
        return '"' . str_replace(['\\', '"'], ['\\\\', '\\"'], $name) . '"';
    }
    return mh_subject($name);
}

function mh_headers(array $cfg, string $replyTo): string
{
    $fromEmail = mh_line((string) ($cfg['from_email'] ?? ''));
    $name = mh_display_name((string) ($cfg['from_name'] ?? ''));
    $h = [
        'Date: ' . date('r'),
        'From: ' . ($name !== '' ? $name . ' ' : '') . '<' . $fromEmail . '>',
        'MIME-Version: 1.0',
        'Content-Type: text/plain; charset=UTF-8',
        'Content-Transfer-Encoding: base64',
    ];
    if ($replyTo !== '') {
        $h[] = 'Reply-To: ' . mh_line($replyTo);
    }
    return implode("\r\n", $h);
}

function mh_body(string $body): string
{
    $body = str_replace("\n", "\r\n", str_replace(["\r\n", "\r"], "\n", $body));
    return chunk_split(base64_encode($body), 76, "\r\n");
}

/* ---------- Method 1: PHP mail() ---------- */
function mh_phpmail(array $cfg, string $to, string $subject, string $body, string $replyTo): bool
{
    $from = mh_line((string) ($cfg['from_email'] ?? ''));
    $extra = PHP_OS_FAMILY === 'Windows' ? '' : '-f' . $from;
    $ok = @mail($to, mh_subject($subject), mh_body($body), mh_headers($cfg, $replyTo), $extra);
    if (!$ok) {
        mh_last_error('PHP mail() returned false. This server has no mail sending set up (common on a local PC). Try method "smtp".');
    }
    return $ok;
}

/* ---------- Method 2: SMTP (a small built-in client, no extra library needed) ---------- */
function mh_smtp_fail($fp, string $step, string $reply): bool
{
    mh_last_error('SMTP ' . $step . ' failed: ' . mh_line($reply));
    if (is_resource($fp)) {
        fclose($fp);
    }
    return false;
}

function mh_smtp(array $cfg, string $to, string $subject, string $body, string $replyTo): bool
{
    $s = is_array($cfg['smtp'] ?? null) ? $cfg['smtp'] : [];
    $host = (string) ($s['host'] ?? '');
    $port = (int) ($s['port'] ?? 465);
    $secure = (string) ($s['secure'] ?? 'ssl');
    $user = (string) ($s['username'] ?? '');
    $pass = (string) ($s['password'] ?? '');
    $from = mh_line((string) ($cfg['from_email'] ?? ''));
    $verify = ($s['verify_tls'] ?? true) !== false;

    if ($host === '' || $user === '' || $pass === '') {
        mh_last_error('SMTP host, username or password is empty in admin/mail-config.php.');
        return false;
    }

    $ctx = stream_context_create(['ssl' => [
        'verify_peer' => $verify, 'verify_peer_name' => $verify, 'SNI_enabled' => true, 'peer_name' => $host,
    ]]);
    $fp = @stream_socket_client(($secure === 'ssl' ? 'ssl://' : 'tcp://') . $host . ':' . $port, $errno, $errstr, 10, STREAM_CLIENT_CONNECT, $ctx);
    if (!$fp) {
        mh_last_error('Could not connect to ' . $host . ':' . $port . ' (' . ($errstr !== '' ? $errstr : 'error ' . $errno) . ').');
        return false;
    }
    stream_set_timeout($fp, 10);

    $read = static function ($fp): array {
        $text = '';
        $code = 0;
        while (($line = fgets($fp, 515)) !== false) {
            $text .= $line;
            $code = (int) substr($line, 0, 3);
            if (strlen($line) < 4 || $line[3] !== '-') {
                break;
            }
        }
        return [$code, trim($text)];
    };
    $cmd = static function ($fp, string $line) use ($read): array {
        fwrite($fp, $line . "\r\n");
        return $read($fp);
    };

    [$c, $t] = $read($fp);
    if ($c !== 220) {
        return mh_smtp_fail($fp, 'greeting', $t);
    }

    $server = (string) ($_SERVER['SERVER_NAME'] ?? '');
    $name = preg_match('/^[A-Za-z0-9.\-]+$/', $server) === 1 ? $server : 'localhost';

    [$c, $t] = $cmd($fp, 'EHLO ' . $name);
    if ($c !== 250) {
        return mh_smtp_fail($fp, 'EHLO', $t);
    }

    if ($secure === 'tls') {
        [$c, $t] = $cmd($fp, 'STARTTLS');
        if ($c !== 220) {
            return mh_smtp_fail($fp, 'STARTTLS', $t);
        }
        if (!@stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
            return mh_smtp_fail($fp, 'STARTTLS', 'could not start encryption (certificate problem?)');
        }
        [$c, $t] = $cmd($fp, 'EHLO ' . $name);
        if ($c !== 250) {
            return mh_smtp_fail($fp, 'EHLO', $t);
        }
    }

    [$c, $t] = $cmd($fp, 'AUTH LOGIN');
    if ($c !== 334) {
        return mh_smtp_fail($fp, 'AUTH', $t);
    }
    [$c, $t] = $cmd($fp, base64_encode($user));
    if ($c !== 334) {
        return mh_smtp_fail($fp, 'login (username)', $t);
    }
    [$c, $t] = $cmd($fp, base64_encode($pass));
    if ($c !== 235) {
        return mh_smtp_fail($fp, 'login (wrong password or app password needed)', $t);
    }

    [$c, $t] = $cmd($fp, 'MAIL FROM:<' . $from . '>');
    if ($c !== 250) {
        return mh_smtp_fail($fp, 'MAIL FROM', $t);
    }
    [$c, $t] = $cmd($fp, 'RCPT TO:<' . $to . '>');
    if ($c !== 250 && $c !== 251) {
        return mh_smtp_fail($fp, 'RCPT TO', $t);
    }
    [$c, $t] = $cmd($fp, 'DATA');
    if ($c !== 354) {
        return mh_smtp_fail($fp, 'DATA', $t);
    }

    $message = 'To: ' . $to . "\r\n"
        . 'Subject: ' . mh_subject($subject) . "\r\n"
        . mh_headers($cfg, $replyTo) . "\r\n\r\n"
        . mh_body($body);
    $message = (string) preg_replace('/^\./m', '..', $message);
    fwrite($fp, $message . "\r\n.\r\n");
    [$c, $t] = $read($fp);
    if ($c !== 250) {
        return mh_smtp_fail($fp, 'sending the message', $t);
    }

    @$cmd($fp, 'QUIT');
    fclose($fp);
    return true;
}

/* ---------- Send one email with whichever method is switched on ---------- */
function mh_send(string $to, string $subject, string $body, string $replyTo = ''): bool
{
    mh_last_error('');
    $cfg = mh_cfg();
    $to = mh_line($to);
    $from = mh_line((string) ($cfg['from_email'] ?? ''));

    if (filter_var($to, FILTER_VALIDATE_EMAIL) === false) {
        mh_last_error('The recipient address is not valid.');
    } elseif (filter_var($from, FILTER_VALIDATE_EMAIL) === false) {
        mh_last_error('"from_email" in admin/mail-config.php is not a valid address.');
    } else {
        try {
            $ok = (($cfg['method'] ?? 'smtp') === 'mail')
                ? mh_phpmail($cfg, $to, $subject, $body, $replyTo)
                : mh_smtp($cfg, $to, $subject, $body, $replyTo);
            if ($ok) {
                return true;
            }
        } catch (Throwable $e) {
            mh_last_error($e->getMessage());
        }
    }
    mh_log('FAILED to=' . $to . ' subject=' . mh_line($subject) . ' error=' . mh_last_error());
    return false;
}

/* ---------- Text of the emails ---------- */
function mh_site_config(): array
{
    $raw = @file_get_contents(dirname(__DIR__) . '/site-config.js');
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

function mh_when(array $r, string $lang): string
{
    $date = (string) ($r['date'] ?? '');
    $time = (string) ($r['time'] ?? '');
    $ts = strtotime($date);
    if ($ts === false) {
        return trim($date . ' ' . $time);
    }
    if ($lang === 'ja') {
        $w = ['日', '月', '火', '水', '木', '金', '土'];
        return date('Y年n月j日', $ts) . '（' . $w[(int) date('w', $ts)] . '）' . $time;
    }
    return date('D j M Y', $ts) . ', ' . $time;
}

function mh_admin_url(): string
{
    $host = (string) ($_SERVER['HTTP_HOST'] ?? '');
    if (preg_match('/^[A-Za-z0-9.\-:\[\]]+$/', $host) !== 1) {
        return '';
    }
    $https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
    $dir = rtrim(str_replace('\\', '/', dirname((string) ($_SERVER['SCRIPT_NAME'] ?? '/'))), '/');
    return ($https ? 'https' : 'http') . '://' . $host . $dir . '/admin/reservations.php';
}

/* Email to the restaurant: a new request has arrived. */
function mh_notify_new(array $r): bool
{
    $cfg = mh_cfg();
    if (($cfg['notify_owner'] ?? true) === false) {
        return true;
    }
    $to = (string) ($cfg['notify_to'] ?? '');
    if ($to === '') {
        return true;
    }
    $langNames = ['en' => 'English', 'ja' => '日本語', 'ne' => 'Nepali', 'ko' => 'Korean', 'vi' => 'Vietnamese', 'zh' => 'Chinese'];
    $lang = (string) ($r['lang'] ?? 'en');
    $url = mh_admin_url();

    $body = "A new reservation request has arrived.\n\n"
        . 'Request number: ' . ($r['id'] ?? '') . "\n"
        . 'Date and time: ' . mh_when($r, 'en') . "\n"
        . 'Guests: ' . (int) ($r['guests'] ?? 0) . "\n"
        . 'Name: ' . ($r['name'] ?? '') . "\n"
        . 'Phone: ' . ($r['phone'] ?? '') . "\n"
        . 'Email: ' . ($r['email'] ?? '') . "\n"
        . 'Customer language: ' . ($langNames[$lang] ?? $lang) . "\n"
        . (($r['notes'] ?? '') !== '' ? "Allergies / requests: " . $r['notes'] . "\n" : '')
        . ($url !== '' ? "\nConfirm or cancel it here:\n" . $url . "\n" : '')
        . "\nYou can reply to this email to write to the customer.";

    return mh_send(
        $to,
        'New reservation request: ' . mh_when($r, 'en') . ', ' . (int) ($r['guests'] ?? 0) . ' guests',
        $body,
        (string) ($r['email'] ?? '')
    );
}

/* Email to the customer. $kind: 'received', 'confirmed' or 'cancelled'. Returns 'sent', 'failed' or 'off'. */
function mh_notify_customer(array $r, string $kind): string
{
    $cfg = mh_cfg();
    if (($cfg['customer_emails'] ?? true) === false) {
        return 'off';
    }
    $to = (string) ($r['email'] ?? '');
    if ($to === '' || !in_array($kind, ['received', 'confirmed', 'cancelled'], true)) {
        return 'failed';
    }

    $lang = ((string) ($r['lang'] ?? 'en')) === 'ja' ? 'ja' : 'en';   // other languages use English for now
    $site = (string) ($cfg['site_name'] ?? 'Masala House');
    $phone = (string) (mh_site_config()['phone'] ?? '');
    $guests = (int) ($r['guests'] ?? 0);

    $T = [
        'en' => [
            'received' => ['We received your reservation request',
                "Hello {name},\n\nThank you for your reservation request at {site}. This is not a confirmed booking yet. We will confirm your table by email or phone.\n\nRequest number: {id}\nDate and time: {when}\nGuests: {guests}\n\n{phoneLine}\n{site}"],
            'confirmed' => ['Your reservation is confirmed',
                "Hello {name},\n\nYour table at {site} is confirmed.\n\nRequest number: {id}\nDate and time: {when}\nGuests: {guests}\n\nWe look forward to seeing you.\n{phoneLine}\n{site}"],
            'cancelled' => ['Your reservation has been cancelled',
                "Hello {name},\n\nYour reservation at {site} for {when} ({guests} guests) has been cancelled.\n\nIf you would like another date or time, please send a new request on our website or call us.\n{phoneLine}\n{site}"],
            'phoneLine' => 'To change or cancel, please call us: {phone}',
        ],
        'ja' => [
            'received' => ['ご予約リクエストを受け付けました',
                "{name} 様\n\n{site}へのご予約リクエストをありがとうございます。まだご予約は確定しておりません。メールまたはお電話でお席を確認し、改めてご連絡いたします。\n\n受付番号：{id}\nご希望日時：{when}\n人数：{guests}名\n\n{phoneLine}\n{site}"],
            'confirmed' => ['ご予約が確定しました',
                "{name} 様\n\n{site}のご予約が確定しました。\n\n受付番号：{id}\nご予約日時：{when}\n人数：{guests}名\n\nご来店をお待ちしております。\n{phoneLine}\n{site}"],
            'cancelled' => ['ご予約をキャンセルしました',
                "{name} 様\n\n{site}の{when}（{guests}名）のご予約をキャンセルしました。\n\n別の日時をご希望の場合は、ウェブサイトから改めてリクエストいただくか、お電話ください。\n{phoneLine}\n{site}"],
            'phoneLine' => '変更・キャンセルはお電話ください：{phone}',
        ],
    ];

    $phoneLine = $phone !== '' ? strtr($T[$lang]['phoneLine'], ['{phone}' => $phone]) : '';
    $vars = [
        '{name}' => (string) ($r['name'] ?? ''), '{site}' => $site, '{id}' => (string) ($r['id'] ?? ''),
        '{when}' => mh_when($r, $lang), '{guests}' => (string) $guests, '{phoneLine}' => $phoneLine,
    ];
    [$subject, $body] = $T[$lang][$kind];

    return mh_send($to, $subject, trim(strtr($body, $vars)), (string) ($cfg['reply_to'] ?? '')) ? 'sent' : 'failed';
}
