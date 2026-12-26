<?php

/**
 * @file
 * Generates the RSS feeds for currently sitting MPs.
 */

include dirname(__FILE__) . '/../www/includes/easyparliament/init.php';

use OpenAustralia\TWFY\Models\Member;
use OpenAustralia\TWFY\Parliament\MemberUrls;

// Where all the RSS feeds go.
$rsspath = BASEDIR . '/rss/mp/';

// Make things group writable.
umask(002);

$HANSARDLIST = new HANSARDLIST();

// Get all the person ids we need feeds for...
$people = Member::federal()
  ->selectRaw("person_id, group_concat(member_id order by member_id separator ',') as member_ids")
  ->groupBy('person_id')
  ->havingRaw('max(left_house) = ?', [Member::NO_END_DATE])
  ->get();
if ($people->isEmpty()) {
    exit;
}

$starttime = time();
foreach ($people as $person) {
    $person_id = $person->person_id;
    $member_ids = $person->member_ids;

    $args = ['member_ids' => $member_ids];
    $speeches = $HANSARDLIST->display('person', $args, 'none');

    $rsstext = twfy_laravel()->make('view')->make('members.feed', [
        'name' => Member::latestForPerson($person_id)->full_name,
        'site' => 'https://' . DOMAIN,
        'url' => MemberUrls::person($person_id),
        'rows' => $speeches['rows'] ?? [],
    ])->render();

    // Write the text to the file...
    $filename = $rsspath . $person_id . '.rdf';
    $fh = fopen($filename, "w");
    if (fwrite($fh, $rsstext) === false) {
        echo "Could not write to file ($filename)\n";
    }
    fclose($fh);

}

// Print "Took " . (time()-$starttime) . " seconds\n";.
