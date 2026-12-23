<?php

/**
 * @file
 * The router for PHP's built-in server when the API specs run, standing in for Apache.
 *
 * It sends /api addresses where conf/httpd-docker.conf and production's rules send them. When the API moves to
 * Laravel, this is the file to change, as Apache's rules change, and the specs themselves stay the same.
 *
 * The page is required at the top level, not in a function, as the legacy pages set globals.
 */

// The built-in server skips auto_prepend_file for its router, so ApiServer can't add coverage that way.
require __DIR__ . '/subprocess-coverage.php';

$api_router_path = (string) parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$api_router_script = null;
$api_router_vars = [];

if (preg_match('#^/api/((get|convert).*)$#', $api_router_path, $api_router_match)) {
    $api_router_script = 'api/index.php';
    $api_router_vars = ['method' => $api_router_match[1]];
} elseif (preg_match('#^/api/docs/?$#', $api_router_path)) {
    header('Location: /api/', true, 302);
    return true;
} elseif (preg_match('#^/api/docs/(.*)$#', $api_router_path, $api_router_match)) {
    $api_router_script = 'api/index.php';
    $api_router_vars = ['docs' => '1', 'method' => $api_router_match[1]];
} elseif (preg_match('#^/api/key/?$#', $api_router_path)) {
    // Production finds key.php through MultiViews.
    $api_router_script = 'api/key.php';
} elseif (preg_match('#^/api/?$#', $api_router_path)) {
    $api_router_script = 'api/index.php';
} else {
    return false;
}

// As a rewrite rule with QSA does, the rule's variables come first, so one the request sends itself wins.
$_GET = array_merge($api_router_vars, $_GET);
$api_router_file = dirname(__DIR__, 3) . '/www/docs/' . $api_router_script;
$_SERVER['SCRIPT_NAME'] = $_SERVER['PHP_SELF'] = '/' . $api_router_script;
$_SERVER['SCRIPT_FILENAME'] = $api_router_file;
chdir(dirname($api_router_file));
require $api_router_file;
