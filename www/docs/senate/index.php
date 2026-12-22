<?php

/**
 * @file
 */

include_once __DIR__ . "/../../includes/easyparliament/init.php";

// Old links named a Senate item as ?gid=. The debate pages read ?id=.
if (get_http_var('gid') != '' && get_http_var('id') == '') {
    $query = $_GET;
    $query['id'] = $query['gid'];
    unset($query['gid']);
    header('Location: ' . WEBPATH . 'senate/?' . http_build_query($query), true, 301);
    exit;
}

// Apache sends a day (?d= without ?c=) and an item (?id=) to Laravel. This hands them over where it doesn't.
if ((get_http_var('d') != '' && get_http_var('c') == '') || get_http_var('id') != '') {
    include __DIR__ . '/../laravel.php';
    exit;
}

if (get_http_var('d') != '') {
    $this_page = 'lordsdebatescolumn';
    $args = [
        'date' => get_http_var('d'),
        'column' => get_http_var('c')
    ];
    $LIST = new LORDSDEBATELIST();
    $LIST->display('column', $args);

} elseif (get_http_var('y') != '') {

    // Show a calendar for a particular year's debates.

    $this_page = 'lordsdebatesyear';

    if (is_numeric(get_http_var('y'))) {
        $pagetitle = $DATA->page_metadata($this_page, 'title');
        $DATA->set_page_metadata($this_page, 'title', $pagetitle . ' ' . get_http_var('y'));
    }

    $PAGE->page_start();

    $PAGE->stripe_start();

    $args = [
        'year' => get_http_var('y')
    ];

    $LIST = new LORDSDEBATELIST();

    $LIST->display('calendar', $args);

    $PAGE->stripe_end([
        [
            'type' => 'nextprev'
        ],
        [
            'type' => 'include',
            'content' => "holdebates"
        ]
    ]);

} else {
    // No date or debate id. Show recent years with debates on.

    $this_page = "lordsdebatesfront";

    $PAGE->page_start();

    $PAGE->stripe_start();
    ?>
    <h4>Busiest debates from the most recent week</h4>
    <?php

    $LORDSDEBATELIST = new LORDSDEBATELIST();
    $LORDSDEBATELIST->display('biggest_debates', ['days' => 7, 'num' => 20]);

    $rssurl = $DATA->page_metadata($this_page, 'rss');
    $PAGE->stripe_end([
        [
            'type' => 'nextprev'
        ],
        [
            'type' => 'include',
            'content' => 'calendar_holdebates'
        ],
        [
            'type' => 'include',
            'content' => "holdebates"
        ],
        [
            'type' => 'html',
            'content' => '<div class="block"><h4><a href="' . WEBPATH . $rssurl . '">RSS feed of most recent debates</a></h4></div>'
        ]
    ]);

}

$PAGE->page_end();

twfy_debug_timestamp("page end");
