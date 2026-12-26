<?php

namespace OpenAustralia\TWFY\Alerts;

use OpenAustralia\TWFY\Models\Alert;
use OpenAustralia\TWFY\Models\Member;

/**
 * What an alert is about, in words for its pages.
 */
final class Criteria
{
    /**
     * What an alert is about, as "Jane Example mentions 'budget'", or null when it is about nothing known.
     */
    public static function describe(?Member $person, string $keyword): ?string
    {
        return match (true) {
            $person !== null && $keyword !== '' => $person->full_name." mentions '$keyword'",
            $person !== null => $person->full_name.' contributes',
            $keyword !== '' => "'$keyword' is mentioned",
            default => null,
        };
    }

    /**
     * What a stored alert is about.
     */
    public static function of(Alert $alert): ?string
    {
        $personId = $alert->personId();

        return self::describe($personId !== null ? self::latestTerm($personId) : null, $alert->keywords());
    }

    /**
     * Someone's latest term, or null when there is nobody with that person_id.
     */
    public static function latestTerm(int $personId): ?Member
    {
        return Member::query()->where('person_id', $personId)->orderByDesc('entered_house')->first();
    }
}
