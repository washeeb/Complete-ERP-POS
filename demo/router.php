<?php

// The sales demo on the presenter's computer (start-demo.ps1): PHP's own web server keeps the demo's settings, which `artisan serve` drops.
$public = realpath(__DIR__.'/../server/public');
chdir($public);
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
if ($path !== '/' && file_exists($public.$path)) {
    return false; // a built file or folder (/office/ opens its index.html): served as it is, as artisan serve does
}
// Everything else goes to Laravel, as under artisan serve (the built-in server would treat /office/ as the script's folder).
$_SERVER['SCRIPT_NAME'] = $_SERVER['PHP_SELF'] = '/index.php';
$_SERVER['SCRIPT_FILENAME'] = $public.'/index.php';

require $public.'/index.php';
