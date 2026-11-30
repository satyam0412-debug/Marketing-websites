<?php
/*
 * Email settings for the reservation system.
 * Keep this file private: it can hold a mailbox password.
 */
return [

    // ===== SWITCH HERE =====
    // 'smtp' = sends through a real mailbox (recommended, rarely lands in spam)
    // 'mail' = uses the hosting server's built-in PHP mail() (no login needed, but often needs hosting setup)
    'method' => 'smtp',

    // Who receives the "new reservation request" email (the restaurant).
    'notify_to' => 'abcdef.net',

    // Shown as the sender of every email.
    // smtp: must be the mailbox you log in with below.
    // mail: should be an address on the restaurant's own domain, e.g. reservations@yourrestaurant.jp
    'from_email' => 'system@gmail.com',
    'from_name'  => 'Masala House',

    // Where customers' replies go (the restaurant).
    'reply_to' => 'abcad.net',

    // Name used inside the emails.
    'site_name' => 'Masala House',

    // true = also email the customer (request received, confirmed, cancelled). false = restaurant email only.
    'customer_emails' => false,
    // true = email the restaurant when a new request arrives.
    'notify_owner' => true,

    // ===== Only used when method is 'smtp' =====
    'smtp' => [
        'host'     => 'smtp.gmail.com',
        'port'     => 465,
        'secure'   => 'ssl',            // 'ssl' with port 465, or 'tls' with port 587
        'username' => 'system@gmail.com',
        'password' => '',               // Gmail needs a 16-letter "App password", not your normal password
        'verify_tls' => true,           // only set false while testing on your own PC if you see a certificate error
    ],
];
