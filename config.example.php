<?php
// Settings of the voting app. Explanations are below the list.
return [
    'admin_password_hash'  => '',
    'language'             => 'en',
    'default_title'        => '',
    'voting_slips'         => false,

    'turnstile_enabled'    => false,
    'turnstile_site_key'   => '',
    'turnstile_secret_key' => '',

    'trusted_proxies'      => [],
    'ip_header'            => 'X-Forwarded-For',

    'timezone'             => 'Europe/Helsinki',
    'max_questions'        => 20,
    'data_dir'             => '',
    'poll_ms'              => 2000,
    'poll_background_ms'   => 10000,
];

/*
 * Copy this file to config.php, or open the site in a browser without a
 * config.php: the setup page then makes the file for you.
 *
 * admin_password_hash   Hash of the admin password. The password itself is not stored.
 *                       php -r "echo password_hash('your password', PASSWORD_DEFAULT);"
 * language              Default language: 'en' English, 'fi' Finnish, 'sv' Swedish.
 *                       Visitors can switch it at the bottom of the page.
 * default_title         Title when no vote is open. Empty = "Voting" in the current language.
 * voting_slips          true  = printable QR slips can be used: one vote per slip, no names stored.
 *                       false = people vote by typing their name. Anyone can type any name.
 *
 * turnstile_enabled     Cloudflare Turnstile on the admin login (optional).
 * turnstile_site_key    Site key from Cloudflare.
 * turnstile_secret_key  Secret key from Cloudflare. Never publish this.
 *
 * trusted_proxies       Only behind a reverse proxy (Nginx Proxy Manager, Cloudflare etc.):
 *                       its addresses or networks, e.g. ['127.0.0.1', '172.16.0.0/12'].
 * ip_header             Header with the visitor's IP. Cloudflare: 'CF-Connecting-IP'.
 *
 * timezone              Time zone of the times shown.
 * max_questions         Maximum number of questions in one vote.
 * data_dir              Database folder. Empty = data/ next to index.php. The safest place
 *                       is a folder that cannot be reached with a browser.
 * poll_ms               How often phones check for changes, in milliseconds.
 * poll_background_ms    The same when the page is in the background.
 */
