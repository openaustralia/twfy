<?php
// For displaying the main Hansard content listings (by date).

// Remember, we are currently within the DEBATELIST or WRANSLISTS class,
// in the render() function.

// The array $data will be packed full of luverly stuff about hansard objects.
// See the bottom of hansard_column.php for information about its structure and contents...

global $PAGE, $DATA, $this_page, $hansardmajors;

twfy_debug("TEMPLATE", "hansard_column.php");

$PAGE->page_start();

$PAGE->stripe_start();

print_r($data);
if (isset($data)) {

    $prevlevel = '';

    print "\t\t\t\t<ul id=\"hansard-day\">\n";

    // Cycle through each row...
    for ($i = 0; $i < count($data); $i++) {
        $row = $data[$i];

        // Start a top-level item, eg a section.
        if ($row['htype'] == '10') {

            if ($prevlevel == 'sub') {
                print "\t\t\t\t\t</ul>\n\t\t\t\t</li>\n";

            } elseif ($prevlevel == 'top') {
                print "</li>\n";
            }

            print "\t\t\t\t<li>";

            // Start a sub-level item, eg a subsection.
        } else {

            if ($prevlevel == '') {
                print "\t\t\t\t<li>\n";

            } elseif ($prevlevel == 'top') {
                print "\n\t\t\t\t\t<ul>\n";
            }
            print "\t\t\t\t\t<li>";
        }


        // Are we going to make this (sub)section a link
        // and does it contain printable speeches?
        if ($row['htype'] == '10' && isset($row['excerpt']) && strstr($row['excerpt'], "was asked&#8212;")) {
            // We fake it here. We hope this section only has a single line like
            // "The Secretary of State was asked-" and we don't want to make it a link.
            $has_content = false;

        } elseif (isset($row['contentcount']) && $row['contentcount'] > 0) {
            $has_content = true;
        } else {
            $has_content = false;
        }


        if ($has_content) {

            print '<a href="' . $row['listurl'] . '"><strong>' . $row['body'] . '</strong></a> ';

            // For the "x speeches" text.
            $moreinfo = array();

            if ($hansardmajors[$row['major']]['type'] != 'other') {
                // All wrans have 2 speeches, so no need for this.
                // All WMS have 1 speech
                $plural = $row['contentcount'] == 1 ? 'speech' : 'speeches';
                $moreinfo[] = $row['contentcount'] . " $plural";
            }

            if (count($moreinfo) > 0) {
                print "<small>(" . implode(', ', $moreinfo) . ") </small>";
            }

        } else {
            // Nothing in this item, so no link.
            print '<strong>' . $row['body'] . '</strong>';
        }


        if (isset($row['excerpt'])) {
            print "<br>\n\t\t\t\t\t<span class=\"excerpt-debates\">" . trim_characters($row['excerpt'], 0, 200) . "</span>";
        }


        // End a top-level item.
        if ($row['htype'] == '10') {
            $prevlevel = 'top';

            // End a sub-level item.
        } else {
            print "</li>\n";
            $prevlevel = 'sub';
        }


    } // End cycling through rows.

    if ($prevlevel == 'sub') {
        // Finish final sub-level list.
        print "\t\t\t\t\t</ul>\n\t\t\t\t\t</li>\n";
    }

    print "\n\t\t\t\t</ul> <!-- end hansard-day -->\n";

} // End display of rows.
else {

    ?>
    <p>No data to display.</p>
    <?php
}

$sidebar = $hansardmajors[$this->major]['sidebar'];

$PAGE->stripe_end(array(
    array(
        'type' => 'nextprev'
    ),
    array(
        'type' => 'include',
        'content' => 'calendar_' . $sidebar
    ),
    array(
        'type' => 'include',
        'content' => $sidebar
    )
));

/*

Structure of the $data array.

(Notes for the diagram below...)
The 'info' section is metadata about the results set as a whole.

'rows' is an array of items to display, each of which has a set of Hansard object data and more. The item could be a section heading, subsection, speech, written question, procedural, etc, etc.


In the diagram below, 'HansardObjectData' indicates a standard set of key/value
pairs along the lines of:
    'epobject_id'	=> '31502',
    'gid'			=> '2003-12-31.475.3',
    'hdate'			=> '2003-12-31',
    'htype'			=> '12',
    'body'			=> 'A lot of text here...',
    'listurl'		=> '/debates/?id=2003-12-31.475.0#g2003-12-31.475.3',
    'commentsurl'	=> '/debate/?id=2003-12-31.475.3',
    'speaker_id'	=> '931',
    'speaker'		=> array (
        'member_id'		=> '931',
        'first_name'	=> 'Peter',
        'last_name'		=> 'Hain',
        'constituency'	=> 'Neath',
        'party'			=> 'Lab',
        'url'			=> '/member/?id=931'
    ),
    'totalcomments'	=> 5,
    'comment'		=> array (
        'user_id'		=> '45',
        'body'			=> 'Comment text here...',
        'posted'		=> '2003-12-31 23:00:00',
        'username'		=> 'William Thornton',
    ),
    etc.

Note: There are two URLs.
    'listurl' is a link to the item in context, in the list view.
    'commentsurl' is the page where we can see this item and all its comments.

Note: Speaker's only there if there is a speaker for this item.


$data = array (

    'info' => array (
        'date'	=> '2003-12-31',
        'text'	=> 'A brief bit of text for a title...',
        'searchwords' => array ('fox', 'hunting')
    ),

    'rows' => array (
        0 => array ( HansardObjectData ),
        1 => array ( HansardObjectData ), etc...
    )
);


*/
?>
