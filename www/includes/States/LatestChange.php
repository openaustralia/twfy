<?php

namespace OpenAustralia\TWFY\States;

use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use OpenAustralia\TWFY\Models\Member;
use OpenAustralia\TWFY\Parliament\StateChamber;
use stdClass;

/**
 * The last change in who sits in a state parliament's house: someone joined, left or changed party, or a new term began.
 *
 * Some parliaments don't record why a member joined or left, so this gives a reason only when there is one.
 */
final readonly class LatestChange
{
    /** How many of the latest starts, and ends, to look through. More than any house has members. */
    private const LOOK_BACK = 150;

    /** The start date stored for a term whose start is not known. */
    private const UNKNOWN_START = '1000-01-01';

    /**
     * Holds the change. Use byHouse().
     *
     * @param  Carbon  $date
     *                        When it was.
     * @param  string  $kind
     *                        One of joined, left, party or election.
     * @param  string  $text
     *                        What happened, which follows the member's name when there is one.
     * @param  Member|null  $member
     *                               The one member it was about, if it was one.
     */
    private function __construct(
        public Carbon $date,
        public string $kind,
        public string $text,
        public ?Member $member = null,
    ) {}

    /**
     * The last change in each house. A house with none recorded is left out.
     *
     * @param  array<StateChamber>  $chambers
     *                                         The houses.
     * @return Collection<int, self>
     *                               The changes, by house number.
     */
    public static function byHouse(array $chambers): Collection
    {
        // Plain rows, as making hundreds of models for each house is slow.
        $latest = fn (string $column): Collection => Member::inHouses($chambers)
            ->where($column, '<=', Carbon::today()->toDateString())
            ->where($column, '>', self::UNKNOWN_START)
            ->orderByDesc($column)
            ->groupLimit(self::LOOK_BACK, 'house')
            ->toBase()
            ->get(['member_id', 'person_id', 'house', 'party', 'entered_house', 'left_house', 'entered_reason', 'left_reason'])
            ->groupBy('house');
        $joined = $latest('entered_house');
        $left = $latest('left_house');

        $changes = collect($chambers)
            ->mapWithKeys(fn (StateChamber $chamber): array => [
                $chamber->number() => self::latest($chamber, $joined->get($chamber->number(), collect()), $left->get($chamber->number(), collect())),
            ])
            ->filter();
        $members = Member::findMany($changes->pluck('memberId')->filter())->keyBy('member_id');

        return $changes->map(fn (array $change): self => new self($change['date'], $change['kind'], $change['text'], $members->get($change['memberId'])));
    }

    /**
     * One house's last change, or null when none is recorded.
     *
     * @param  Collection<int, stdClass>  $joined
     *                                             The house's latest terms to start.
     * @param  Collection<int, stdClass>  $left
     *                                           The house's latest terms to end.
     * @return array{date: Carbon, kind: string, text: string, memberId: int|null}|null
     */
    private static function latest(StateChamber $chamber, Collection $joined, Collection $left): ?array
    {
        $joined = $joined->groupBy('entered_house');
        $left = $left->groupBy('left_house');
        $terms = $joined->concat($left)->flatten(1)->unique('member_id')->groupBy('person_id');

        foreach ($joined->keys()->merge($left->keys())->unique()->sortDesc() as $date) {
            $change = self::on($date, $joined->get($date, collect()), $left->get($date, collect()), $terms, $chamber);
            if ($change !== null) {
                return $change;
            }
        }

        return null;
    }

    /**
     * What changed on a day, or null when the same people sat on, in the same parties.
     *
     * @param  Collection<int, stdClass>  $joined
     *                                             The terms that started that day.
     * @param  Collection<int, stdClass>  $left
     *                                           The terms that ended that day.
     * @param  Collection<int, Collection<int, stdClass>>  $terms
     *                                                             Every term found, by person_id.
     * @return array{date: Carbon, kind: string, text: string, memberId: int|null}|null
     */
    private static function on(string $date, Collection $joined, Collection $left, Collection $terms, StateChamber $chamber): ?array
    {
        $change = fn (string $kind, string $text, ?stdClass $term = null): array => ['date' => Carbon::parse($date), 'kind' => $kind, 'text' => $text, 'memberId' => $term?->member_id];

        if ($joined->where('entered_reason', 'general_election')->count() > 1) {
            return $change('election', 'new term after the '.($chamber->state()->isTerritory() ? 'territory' : 'state').' election');
        }

        $before = fn (stdClass $term): ?stdClass => $terms[$term->person_id]->first(fn (stdClass $other): bool => $other->member_id !== $term->member_id && self::meets($other, $term));
        $after = fn (stdClass $term): ?stdClass => $terms[$term->person_id]->first(fn (stdClass $other): bool => $other->member_id !== $term->member_id && self::meets($term, $other));

        $new = $joined->filter(fn (stdClass $term): bool => $before($term) === null)->values();
        if ($new->isNotEmpty()) {
            return $new->count() === 1 ? $change('joined', self::joinedText($new[0]->entered_reason), $new[0]) : $change('joined', $new->count().' members joined');
        }

        $gone = $left->filter(fn (stdClass $term): bool => $after($term) === null)->values();
        if ($gone->isNotEmpty()) {
            return $gone->count() === 1 ? $change('left', $gone[0]->left_reason === 'died' ? 'died' : 'left', $gone[0]) : $change('left', $gone->count().' members left');
        }

        $moved = $joined->filter(fn (stdClass $term): bool => $term->party !== '' && ! in_array($before($term)->party, ['', $term->party], true))->values();
        if ($moved->isNotEmpty()) {
            return $moved->count() === 1 ? $change('party', "changed party, from {$before($moved[0])->party} to {$moved[0]->party}", $moved[0]) : $change('party', $moved->count().' members changed party');
        }

        return null;
    }

    /**
     * Whether a term starts the day another ends, or the day after.
     */
    private static function meets(stdClass $earlier, stdClass $later): bool
    {
        return $later->entered_house === $earlier->left_house
            || ($later->entered_house > $earlier->left_house && Carbon::parse($earlier->left_house)->addDay()->toDateString() === $later->entered_house);
    }

    /**
     * How a member joined, where it is recorded.
     */
    private static function joinedText(string $reason): string
    {
        return match ($reason) {
            'by_election' => 'joined after a by-election',
            'general_election', 'election' => 'joined after an election',
            'appointed' => 'was appointed',
            default => 'joined',
        };
    }
}
