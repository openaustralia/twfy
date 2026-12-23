<?php

/**
 * @file
 * One user's details, and a form for Superusers to change them.
 */

include_once __DIR__ . "/../../includes/easyparliament/init.php";

use OpenAustralia\TWFY\Admin\UserEditController;

$controller = new UserEditController();

// A saved change redirects back to the page, so it is handled before any of the page is drawn.
$redirect = $controller->update();
if ($redirect !== null) {
    header('Location: ' . $redirect);
    exit;
}

$controller->edit();
