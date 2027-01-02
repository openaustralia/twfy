<?php

/**
 * @file
 */

use Illuminate\Database\Eloquent\Builder;
use OpenAustralia\TWFY\Enums\State;
use OpenAustralia\TWFY\Models\Member;

include_once 'api_getMP.php';

/**
 * Outputs the terms a query finds, each as _api_getMP_row() gives it.
 *
 * @param  Builder<Member>  $query
 *                                  The terms to output.
 */
function _api_getMembers_terms(Builder $query): void
{
    $terms = $query->get();
    $output = $terms->map(fn (Member $term): array => _api_getMP_row(api_row_columns($term)))->all();
    $lastModified = (int) $terms->max(fn (Member $term): int => (int) strtotime((string) $term->getRawOriginal('lastupdate')));
    api_output($output, $lastModified);
}

/**
 * Sitting members whose party contains the search, which can be a party's full name or its short code.
 */
function api_getMembers_party($house, $s)
{
    global $parties;
    $canon_to_short = array_flip($parties);
    if (isset($canon_to_short[ucwords($s)])) {
        $s = $canon_to_short[ucwords($s)];
    }
    _api_getMembers_terms(_api_sitting_members($house)->where('party', 'like', "%$s%"));
}

/**
 * Sitting members whose electorate or state contains the search. A state can be given by its name or its short code,
 * whichever of them we hold it under.
 */
function api_getMembers_state($house, $s)
{
    $state = State::tryFrom(strtolower($s)) ?? collect(State::cases())->first(fn (State $state): bool => strcasecmp($state->title(), $s) === 0);
    $sitting = _api_sitting_members($house);
    _api_getMembers_terms($state === null ? $sitting->where('constituency', 'like', "%$s%") : $sitting->whereIn('constituency', [$state->value, $state->title()]));
}

/**
 * Sitting members whose first name, last name or full name contains the search, and for the Senate, whose state does.
 */
function api_getMembers_search($house, $s): void
{
    $pattern = "%$s%";
    _api_getMembers_terms(_api_sitting_members($house)
        ->where(function (Builder $any) use ($house, $pattern): void {
            $any->where('first_name', 'like', $pattern)
                ->orWhere('last_name', 'like', $pattern)
                ->orWhereRaw("CONCAT(first_name, ' ', last_name) LIKE ?", [$pattern]);
            if ($house == 2) {
                $any->orWhere('constituency', 'like', $pattern);
            }
        }));
}

function api_getMembers_date($house, $date)
{
    if ($date = parse_date($date)) {
        api_getMembers($house, $date['iso']);
    } else {
        api_error('Invalid date format');
    }
}

/**
 * Members of a house on a date, as YYYY-MM-DD, or today.
 */
function api_getMembers($house, ?string $date = null): void
{
    _api_getMembers_terms(_api_sitting_members($house, $date));
}

/**
 * Terms in a house that cover a date, as YYYY-MM-DD, or today.
 *
 * @return Builder<Member>
 *                         The terms, to narrow further.
 */
function _api_sitting_members(int $house, ?string $date = null): Builder
{
    // Today is the database's date, as the old queries' date(NOW()) was, which is UTC.
    return Member::query()->where('house', $house)->coveringDate($date ?? gmdate('Y-m-d'));
}
