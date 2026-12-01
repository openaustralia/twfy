<?php

/**
 * @file
 * The State parliaments page: where debates from state and territory parliaments will be listed.
 */

include_once __DIR__ . '/../../includes/easyparliament/init.php';

$this_page = 'states';

$PAGE->page_start();

$PAGE->stripe_start();

include __DIR__ . '/../../includes/easyparliament/staticpages/states.php';

$PAGE->stripe_end();

$PAGE->page_end();
