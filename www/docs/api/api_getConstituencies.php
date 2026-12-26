<?php

/**
 * @file
 */

use OpenAustralia\TWFY\Models\Member;

function api_getConstituencies_front()
{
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
 * The electorates that exist now whose name contains the search.
 */
function api_getConstituencies_search($s)
{
    api_output(_api_getConstituencies(gmdate('Y-m-d'), $s));
}

/**
 * The electorates on a date whose name contains the search, by name.
 *
 * They are the ones someone has represented since the general election before the date, so one waiting for a by-election
 * or an election is still listed, and an abolished one is not.
 *
 * @param  string  $date
 *                        The date, as YYYY-MM-DD.
 * @param  string  $search
 *                          Text the name contains, or an empty string for every electorate.
 * @return list<array{name: string}>
 *                                   The electorates' names.
 */
function _api_getConstituencies(string $date, string $search = ''): array
{
    $terms = Member::query()->where('house', 1)->where('entered_house', '<=', $date);
    $election = $terms->clone()->where('entered_reason', 'general_election')->max('entered_house');

    return $terms->where('left_house', '>', $election ?? '0000-01-01')
        ->where('constituency', 'like', "%$search%")
        ->distinct()->orderBy('constituency')->pluck('constituency')
        ->map(fn (string $name): array => ['name' => html_entity_decode($name)])->all();
}

function api_getConstituencies_date($date)
{
    if ($parsed_date = parse_date($date)) {
        api_getConstituencies($parsed_date['iso']);
    } else {
        api_error('Invalid date format');
    }
}

/**
 * The electorates on a date, as YYYY-MM-DD, or today.
 */
function api_getConstituencies($date = null)
{
    // Today is the database's date, as the old query's CURRENT_DATE was, which is UTC.
    api_output(_api_getConstituencies($date ?? gmdate('Y-m-d')));
}
