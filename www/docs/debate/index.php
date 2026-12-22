<?php

/**
 * @file
 * Old links to a single speech, as /debate/?id=. The debate pages show a speech on its own.
 */

include_once __DIR__ . "/../../includes/easyparliament/init.php";

if (get_http_var('id') == '') {
    $this_page = 'debate';
    $PAGE->error_message("We need a gid");
    $PAGE->page_end();
    exit;
}

header('Location: ' . WEBPATH . 'debates/?id=' . rawurlencode(get_http_var('id')), true, 301);
