<?php

/**
 * @file
 */

use OpenAustralia\TWFY\Enums\House;
use OpenAustralia\TWFY\Models\Member;
use OpenAustralia\TWFY\Models\Moffice;

include_once __DIR__.'/../../includes/easyparliament/member.php';

function api_getMP_front()
{
    ?>
    <p class="!text-lg !text-slate-900">Fetch a particular member of the House of Representatives.</p>

    <h4>Arguments</h4>
    <dl>
        <dt>id (optional)</dt>
        <dd>If you know the person ID for the member you want (returned from getRepresentatives or elsewhere), this will
            return data for that person. This can be their <kbd>person_id</kbd> or their permanent <kbd>person_guid</kbd>.
        </dd>
        <dt>division (optional)</dt>
        <dd>The name of an electoral division; we will try and work it out from whatever you give us. :)</dd>
        <dt>always_return (optional)</dt>
        <dd>For the division option, sets whether to always try and return a Representative, even if the seat is currently
            vacant.</dd>
        <!--
<dt>extra (optional)</dt>
<dd>Returns extra data in one or more categories, separated by commas.</dd>
-->
    </dl>

    <h4>Example Response</h4>
    <pre>
        [{
            "member_id" : "1",
            "house" : "1",
            "first_name" : "Tony",
            "last_name" : "Abbott",
            "constituency" : "Warringah",
            "party" : "Liberal Party",
            "entered_house" : "1994-03-26",
            "left_house" : "9999-12-31",
            "entered_reason" : "by_election",
            "left_reason" : "still_in_office",
            "person_id" : "10001",
            "person_guid" : "au.org.openaustralia.person.98217819-28c0-4ca0-8b18-b465cce61897",
            "title" : "",
            "lastupdate" : "2008-07-20 22:54:54",
            "full_name" : "Tony Abbott",
            "image" : "/images/mpsL/10001.jpg",
            "office" : [{
                "moffice_id" : "23013",
                "dept" : "",
                "position" : "Leader of the Opposition",
                "from_date" : "2009-12-08",
                "to_date" : "9999-12-31",
                "person" : "10001",
                "source" : ""
            }]
        }]
    </pre>

    <?php
}

function _api_getMP_row(Member $term): array
{
    global $parties;
    $row = api_row_columns($term);
    $row['full_name'] = member_full_name(
        $row['house'],
        $row['title'],
        $row['first_name'],
        $row['last_name'],
        $row['constituency']
    );
    // We need 'name' to maintain backwards compatibility due to OA-476.
    $row['name'] = $row['full_name'];
    if (isset($parties[$row['party']])) {
        $row['party'] = $parties[$row['party']];
    }
    [$image, $sz] = find_rep_image($row['person_id']);
    if ($image) {
        $row['image'] = $image;
    }

    // Ministerialships and Select Committees.

    $offices = Moffice::where('to_date', '9999-12-31')
        ->where('person', $row['person_id'])
        ->orderByDesc('from_date')
        ->get();
    foreach ($offices as $office) {
        $row['office'][] = api_row_columns($office);
    }

    foreach ($row as $k => $r) {
        if (is_string($r)) {
            $row[$k] = html_entity_decode($r);
        }
    }

    $row['person_guid'] = $term->personGuid?->guid;

    return $row;
}

/**
 * Every House of Representatives term of one person, latest first.
 */
function api_getMP_id($id): void
{
    $terms = Member::inHouse(House::Representatives)
        ->with('personGuid')
        ->where('person_id', api_person_id($id))
        ->orderByDesc('left_house')
        ->get();
    if ($terms->isEmpty()) {
        api_error('Unknown person ID', 404);

        return;
    }
    $output = $terms->map(fn (Member $term): array => _api_getMP_row($term))->all();
    $lastModified = $terms->max(fn (Member $term): int => (int) strtotime((string) $term->getRawOriginal('lastupdate')));
    api_output($output, $lastModified);
}

function api_getMP_postcode($pc)
{
    $pc = preg_replace('#[^0-9]#i', '', $pc);

    if (is_postcode($pc)) {
        $constituency = postcode_to_constituency($pc);
        if ($constituency == 'CONNECTION_TIMED_OUT') {
            api_error('Connection timed out', 500);
        } elseif ($constituency) {
            $person = _api_getMP_constituency($constituency);
            $output = $person;
            api_output($output, strtotime($output['lastupdate']));
        } else {
            api_error('Unknown postcode', 404);
        }
    } else {
        api_error('Invalid postcode');
    }
}

function api_getMP_constituency($constituency)
{
    $person = _api_getMP_constituency($constituency);
    if ($person) {
        $output = $person;
        api_output($output, strtotime($output['lastupdate']));
    } else {
        api_error('Unknown constituency, or no MP for that constituency', 404);
    }
}

/**
 * Very similary to MEMBER's constituency_to_person_id
 * Should all be abstracted properly :-/.
 */
function _api_getMP_constituency($constituency)
{

    if ($constituency == '') {
        return false;
    }

    if ($constituency == 'Orkney ') {
        $constituency = 'Orkney &amp; Shetland';
    }

    $normalised = normalise_constituency_name($constituency);
    if ($normalised) {
        $constituency = $normalised;
    }

    $seat = Member::inHouse(House::Representatives)->where('constituency', $constituency);
    $term = (clone $seat)->where('left_reason', 'still_in_office')->first();
    if ($term === null && get_http_var('always_return')) {
        $term = $seat->orderByDesc('left_house')->first();
    }

    return $term === null ? false : _api_getMP_row($term);
}
