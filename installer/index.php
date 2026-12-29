<?php

ini_set('display_errors', '0');
$locator = __DIR__.'/portal-location.php';
if (! is_file($locator)) {
    header('Cache-Control: no-store');
    header('X-Robots-Tag: noindex, nofollow');
    if (basename(explode('?', $_SERVER['REQUEST_URI'], 2)[0]) === 'vw-setup-probe') {
        header('Content-Type: text/plain');
        exit('vw-route-ready');
    }
    $script = str_replace('\\', '/', $_SERVER['SCRIPT_NAME']);
    header('Location: '.rtrim(dirname($script), '/').'/install.php', true, 302);
    exit;
}
if (PHP_VERSION_ID < 80300) {
    http_response_code(503);
    exit('This portal requires PHP 8.3 or newer. Select it for this domain only.');
}
define('VW_PUBLIC_ENTRY', true);
$private = require $locator;
if (! is_string($private) || ! is_file($private.'/public/index.php') || ! is_file($private.'/.env')) {
    http_response_code(503);
    exit('Private application files are unavailable. Restore the private folder and original configuration from backup.');
}
require $private.'/public/index.php';
