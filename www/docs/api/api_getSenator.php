<?php

/**
 * @file
 */

use OpenAustralia\TWFY\Enums\House;
use OpenAustralia\TWFY\Models\Member;

function api_getSenator_front()
{
    ?>
    <p class="!text-lg !text-slate-900">Fetch a particular Senator.</p>

    <h4>Arguments</h4>
    <dl>
        <dt>id (required)</dt>
        <dd>If you know the person ID for the Senator you want, this will return data for that person. This can be their
            <kbd>person_id</kbd> or their permanent <kbd>person_guid</kbd>.</dd>
    </dl>

    <?php
}

function _api_getSenator_row($row)
{
    global $parties;
    $row['full_name'] = member_full_name(
        $row['house'],
        $row['title'],
        $row['first_name'],
        $row['last_name'],
        $row['constituency']
    );
    if (isset($parties[$row['party']])) {
        $row['party'] = $parties[$row['party']];
    }
    $row = array_map(fn ($value): string => html_entity_decode((string) $value), $row);

    return $row;
}

/**
 * Every Senate term of one person, latest first.
 */
function api_getSenator_id(string $id): void
{
    $terms = Member::inHouse(House::Senate)
        ->with('personGuid')
        ->where('person_id', api_person_id($id))
        ->orderByDesc('left_house')
        ->get();
    if ($terms->isEmpty()) {
        api_error('Unknown person ID', 404);

        return;
    }
    // The raw columns, so the output keeps the database's own formats rather than the model's casts.
    $output = $terms->map(fn (Member $term): array => _api_getSenator_row($term->getAttributes()) + ['person_guid' => $term->personGuid?->guid])->all();
    $lastModified = $terms->max(fn (Member $term): int => (int) strtotime((string) $term->getRawOriginal('lastupdate')));
    api_output($output, $lastModified);
}
