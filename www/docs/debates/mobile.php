<?php

/**
 * @file
 */

$_SERVER['DEVICE_TYPE'] = "mobile";

include_once __DIR__ . "/../../includes/easyparliament/init.php";

// The desktop pages draw a day and an item, so send them there.
if ((get_http_var('d') != '' && get_http_var('c') == '') || get_http_var('id') != '') {
    header('Location: ' . WEBPATH . 'debates/?' . http_build_query($_GET), true, 301);
    exit;
}

if (get_http_var('d') != '') {
    $this_page = 'debatescolumn';
    $args = [
        'date' => get_http_var('d'),
        'column' => get_http_var('c'),
        'mobile' => 1,
    ];
    $LIST = new DEBATELIST();
    $LIST->display('column', $args);
} elseif (get_http_var('y') != '') {

    // Show a calendar for a particular year's debates.

    $this_page = 'debatesyear';
    $year = (is_numeric(get_http_var('y'))) ? get_http_var('y') : date('Y');

    $pagetitle = $DATA->page_metadata($this_page, 'title');
    $DATA->set_page_metadata($this_page, 'title', $pagetitle . ' ' . $year);

    $PAGE->page_start_mobile();

    $PAGE->stripe_start();

    $args = [
        'year' => $year
    ];

    $LIST = new DEBATELIST();

    $args['mobile'] = 1;
    $LIST->display('calendar', $args);


    /*
    $PAGE->stripe_end(array(
    array (
    'type' => 'nextprev'
    ),
    array (
    'type' => 'include',
    'content' => "hocdebates"
    )
    ));
     */

} else {
    // No date or debate id. Show recent years with debates on.

    $this_page = "debatesfront";

    $PAGE->page_start_mobile();

    $PAGE->stripe_start();
    ?>
    <h4>Busiest debates from the most recent week</h4>
    <?php

    $DEBATELIST = new DEBATELIST();
    $DEBATELIST->display('biggest_debates', ['days' => 7, 'num' => 20, 'mobile' => 1]);

    $rssurl = $DATA->page_metadata($this_page, 'rss');
    /*
    $PAGE->stripe_end(array(
    array (
    'type' => 'nextprev'
    ),
    array (
    'type' => 'include',
    'content' => 'calendar_hocdebates'
    ),
    array (
    'type' => 'include',
    'content' => "hocdebates"
    ),
    array (
    'type' => 'html',
    'content' => '<div class="block">
    <h4>RSS feed</h4>
    <p><a href="' . WEBPATH . $rssurl . '"><img align="middle" src="' . IMAGEPATH . 'rss.gif' . '" border="0" alt="RSS feed"></a>
    <a href="' . WEBPATH . $rssurl . '">RSS feed of most recent debates</a></p>
    </div>'
    )
    ));
     */
}


// $PAGE->page_end();
$PAGE->page_end_mobile();

twfy_debug_timestamp("page end");
