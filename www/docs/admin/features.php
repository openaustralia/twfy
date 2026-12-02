<?php

/**
 * @file
 * Switches features on or off for the whole site, and for a person.
 */

include_once __DIR__ . "/../../includes/easyparliament/init.php";

use OpenAustralia\TWFY\Admin\FeaturesController;

$controller = new FeaturesController();

// The change redirects back to the page, so it is handled before any of the page is drawn.
$redirect = $controller->update();
if ($redirect !== null) {
    header('Location: ' . $redirect);
    exit;
}

$controller->index();
