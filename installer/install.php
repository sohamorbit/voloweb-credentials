<?php

@ini_set('display_errors', '0');
header('Content-Type: text/html; charset=UTF-8');
header('Cache-Control: no-store, private');
header('X-Robots-Tag: noindex, nofollow, noarchive');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
header('X-Frame-Options: DENY');
header("Content-Security-Policy: default-src 'self'; base-uri 'none'; object-src 'none'; frame-ancestors 'none'; form-action 'self'; connect-src 'self'; script-src 'self'; style-src 'self'; img-src 'self' data:");
function vwStop($message, $status = 503)
{
    http_response_code($status);
    echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>VoloWeb Credentials</title><link rel="stylesheet" href="setup.css"></head><body><main class="stop"><img width="166" src="voloweb.webp" alt="VoloWeb"><h1>Credentials setup</h1><p>'.htmlspecialchars($message, ENT_QUOTES, 'UTF-8').'</p>';
    if ($status === 410) {
        echo '<a class="action" href="./login">Open staff sign-in</a>';
    }
    echo '</main></body></html>';
    exit;
}
if (file_exists(__DIR__.'/portal-location.php')) {
    vwStop('Installation is locked. Your portal is already configured.', 410);
}
if (PHP_VERSION_ID < 80300) {
    vwStop('Choose PHP 8.3 or newer for this domain in cPanel MultiPHP Manager, then reload this page.');
}
if (empty($_SERVER['HTTPS']) || strtolower($_SERVER['HTTPS']) === 'off') {
    vwStop('Open this address with HTTPS. If HTTPS is unavailable, enable SSL for this domain and make sure PHP receives HTTPS requests.', 403);
}
if (! is_file(__DIR__.'/setup-engine.php') || ! is_file(__DIR__.'/setup-page.php')) {
    vwStop('Setup files are missing. Extract the complete installer ZIP into an empty folder.');
}
define('VW_INSTALLER', true);
require __DIR__.'/setup-engine.php';
