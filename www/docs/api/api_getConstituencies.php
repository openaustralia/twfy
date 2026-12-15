<?php

/**
 * @file
 */

use OpenAustralia\TWFY\Enums\House;
use OpenAustralia\TWFY\Models\Member;

/**
 *
 */
function api_getConstituencies_front() {
    ?>
    <p><big>Fetch a list of electoral divisions.</big></p>

    <h4>Arguments</h4>
    <p>Note only one argument can be given at present.</p>
    <dl>
        <dt>postcode (optional)</dt>
        <dd>Fetch the list of electoral divisions that are within the given postcode (there can be more than one)</dd>
        <dt>date (optional)</dt>
        <dd>Fetch the list of electoral divisions as it was on this date.</dd>
        <dt>search (optional)</dt>
        <dd>Fetch the list of electoral divisions that match this search string.</dd>
    </dl>

    <h4>Example Response</h4>
    <pre>[
                    { name : "Warringah" },
                    { name : "Lyons" },
                    { name : "Fairfax" },
                    ...
                ]</pre>

    <?php
}

/**
 *
 */
function api_getConstituencies_search($s) {
    $output = _api_getConstituencies_search($s);
    api_output($output);
}

/**
 * Current divisions whose names contain the search string.
 */
function _api_getConstituencies_search($s) {
    return _api_getConstituencies_on(date('Y-m-d'), $s);
}

/**
 *
 */
function api_getConstituencies_date($date) {
    if ($parsed_date = parse_date($date)) {
        api_getConstituencies($parsed_date['iso']);
    } else {
        api_error('Invalid date format');
    }
}

/**
 *
 */
function api_getConstituencies($date = null) {
    api_output(_api_getConstituencies_on($date ?? date('Y-m-d')));
}

/**
 * The divisions with a Representative on a date, as API rows.
 *
 * Read from the members, as the constituency table is never loaded: divisions.xml holds division elements, which
 * neither loader reads, and gives every division the same dates anyway.
 *
 * @return list<array{name: string}>
 *   The divisions, by name.
 */
function _api_getConstituencies_on(string $date, string $search = ''): array {
    return Member::inHouse(House::Representatives)
      ->coveringDate($date)
      ->where('constituency', 'like', "%$search%")
      ->distinct()
      ->orderBy('constituency')
      ->pluck('constituency')
      ->map(fn (string $name): array => ['name' => html_entity_decode($name)])
      ->all();
}
