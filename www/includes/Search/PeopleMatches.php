<?php

namespace OpenAustralia\TWFY\Search;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use OpenAustralia\TWFY\Enums\House;
use OpenAustralia\TWFY\Enums\State;
use OpenAustralia\TWFY\Models\Member;

/**
 * The people whose names match what was searched for, as the legacy search page found them.
 */
final class PeopleMatches
{
    /**
     * Each person whose first and last names match the words searched for, once, by their federal term if they have one.
     *
     * One word can be either name. Two are a first name then a last name, either way round. With three, the middle word
     * goes with the first or the last.
     *
     * @param  string  $words
     *                         What was searched for.
     * @param  bool  $states
     *                        Whether members of the loaded state parliaments can be shown, as well as federal ones.
     * @return Collection<int, Member>
     *                                 A term for each person, by last name.
     */
    public static function for(string $words, bool $states): Collection
    {
        $names = self::names($words);
        $pairs = match (count($names)) {
            0 => [],
            1 => [[$names[0], null], [null, $names[0]]],
            2 => [[$names[0], $names[1]], [$names[1], $names[0]]],
            default => [["$names[0]_$names[1]", $names[2]], [$names[0], "$names[1]_$names[2]"]],
        };
        if ($pairs === []) {
            return collect();
        }

        $houses = array_map(fn (House $house): int => $house->value, House::cases());
        if ($states) {
            foreach (State::cases() as $state) {
                foreach ($state->chambers() as $chamber) {
                    $houses[] = $chamber->number();
                }
            }
        }

        $terms = Member::query()
            ->whereIn('house', $houses)
            ->where(function (Builder $query) use ($pairs): void {
                foreach ($pairs as [$first, $last]) {
                    $query->orWhere(function (Builder $both) use ($first, $last): void {
                        if ($first !== null) {
                            $both->where('first_name', 'like', "%$first%");
                        }
                        if ($last !== null) {
                            $both->where('last_name', 'like', "%$last%");
                        }
                    });
                }
            })
            ->orderBy('last_name')
            ->orderBy('first_name')
            ->orderBy('person_id')
            ->orderByDesc('entered_house')
            ->get();

        return $terms->groupBy('person_id')
            ->map(fn (Collection $own): Member => $own->first(fn (Member $term): bool => $term->memberHouse()->state() === null) ?? $own->first())
            ->values();
    }

    /**
     * Each word as a LIKE pattern, with "_" for a hyphen or an apostrophe inside it, so any spelling of one matches.
     *
     * @return list<string>
     *                      The patterns.
     */
    private static function names(string $words): array
    {
        $names = [];
        foreach (preg_split('/\s+/', $words) as $word) {
            $name = preg_replace(['/^[^a-z]+|[^a-z]+$/i', '/[^a-z]/iu'], ['', '_'], $word);
            if ((string) $name !== '') {
                $names[] = $name;
            }
        }

        return $names;
    }
}
