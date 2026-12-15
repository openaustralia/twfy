<?php

/**
 * @file
 * The router for PHP's built-in server when the API specs run, standing in for Apache.
 *
 * It sends /api addresses where conf/httpd-docker.conf sends them: Laravel, apart from /api/key.
 *
 * The page is required at the top level, not in a function, as the legacy pages set globals.
 */

$api_router_path = (string) parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);

if (preg_match('#^/api/key/?$#', $api_router_path)) {
    // Production finds key.php through MultiViews.
    $api_router_script = 'api/key.php';
} elseif (preg_match('#^/api(/?$|/docs(/.*)?$|/(get|convert))#', $api_router_path)) {
    $api_router_script = 'laravel.php';
} else {
    return false;
}

$api_router_file = dirname(__DIR__, 3) . '/www/docs/' . $api_router_script;
$_SERVER['SCRIPT_NAME'] = $_SERVER['PHP_SELF'] = '/' . $api_router_script;
$_SERVER['SCRIPT_FILENAME'] = $api_router_file;
chdir(dirname($api_router_file));
require $api_router_file;
