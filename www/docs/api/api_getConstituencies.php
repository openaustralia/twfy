<?php

/**
 * @file
 */

use OpenAustralia\TWFY\Models\Constituency;

/**
 *
 */
function api_getConstituencies_front() {
    ?>
    <p class="!text-lg !text-slate-900">Fetch a list of electoral divisions.</p>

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
 *
 */
function _api_getConstituencies_search($s) {
    // Today is the database's date, as the old query's date(NOW()) was, which is UTC.
    $today = gmdate('Y-m-d');
    $names = Constituency::query()
      ->from('constituency')
      ->join('constituency AS c_main', 'constituency.cons_id', '=', 'c_main.cons_id')
      ->where('c_main.main_name', true)
      ->where('constituency.name', 'like', "%$s%")
      ->where('constituency.from_date', '<=', $today)
      ->where('constituency.to_date', '>=', $today)
      ->pluck('c_main.name');
    $output = [];
    $done = [];
    foreach ($names as $stored) {
        $name = html_entity_decode($stored);
        if (!in_array($name, $done)) {
            $output[] = [
                // 'id' => $q->field($i, 'cons_id'),
                'name' => $name
            ];
            $done[] = $name;
        }
    }
    return $output;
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
    // Today is the database's date, as the old query's CURRENT_DATE was, which is UTC.
    $on = $date ?? gmdate('Y-m-d');
    $names = Constituency::where('main_name', true)
      ->where('from_date', '<=', $on)
      ->where('to_date', '>=', $on)
      ->pluck('name');
    $output = [];
    foreach ($names as $name) {
        $output[] = ['name' => html_entity_decode($name)];
    }
    api_output($output);
}
