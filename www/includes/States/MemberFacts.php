<?php

namespace OpenAustralia\TWFY\States;

use Illuminate\Database\Eloquent\Collection as Members;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use OpenAustralia\TWFY\Enums\State;
use OpenAustralia\TWFY\Models\Member;
use OpenAustralia\TWFY\Parliament\MemberProfile;
use OpenAustralia\TWFY\Parliament\ServiceHistory;
use OpenAustralia\TWFY\Parliament\StateChamber;
use stdClass;

/**
 * What the State and territory parliaments page says about each sitting member when their face is chosen.
 */
final readonly class MemberFacts
{
    /**
     * Holds what the facts are made from. Use load().
     *
     * @param  Collection<int, Members<int, Member>>  $members
     *                                                          Each house's sitting members, by house number.
     * @param  Collection<int, Collection<int, Collection<int, stdClass>>>  $terms
     *                                                                              Their terms, the latest first, by house number then person_id.
     */
    private function __construct(private Collection $members, private Collection $terms) {}

    /**
     * Loads the terms of every house's members together.
     *
     * @param  array<StateChamber>  $chambers
     *                                         The houses.
     * @param  Collection<int, Members<int, Member>>  $members
     *                                                          Each house's sitting members, by house number.
     */
    public static function load(array $chambers, Collection $members): self
    {
        $terms = Member::inHouses($chambers)
            ->whereIn('person_id', $members->flatten(1)->pluck('person_id'))
            ->orderByDesc('entered_house')
            ->select(['house', 'person_id', 'entered_house', 'left_house'])
            ->withMax('speeches as spoke', 'hdate')
            ->toBase()
            ->get()
            ->groupBy(['house', 'person_id']);

        return new self($members, $terms);
    }

    /**
     * Each member's facts, as labels and values in the order to show them. A fact that is not recorded is left out.
     *
     * @param  StateChamber  $chamber
     *                                 The house.
     * @param  bool  $hasDebates
     *                            Whether any of the house's debates are loaded.
     * @return array<int, array<string, string>>
     *                                           The facts, by person_id.
     */
    public function in(StateChamber $chamber, bool $hasDebates): array
    {
        $terms = $this->terms->get($chamber->number());

        return $this->members->get($chamber->number(), collect())->mapWithKeys(fn (Member $member): array => [$member->person_id => array_filter([
            'Party' => $member->party_name,
            self::areaLabel($chamber) => self::isStatewide($chamber) ? 'The whole state' : $member->display_constituency,
            'Member since' => self::since($terms[$member->person_id]),
            'Last spoke' => $hasDebates ? self::spoke($terms[$member->person_id]) : '',
        ], fn (string $value): bool => $value !== '')])->all();
    }

    /**
     * When a member's unbroken time in the house began, as their profile counts it.
     *
     * @param  Collection<int, stdClass>  $terms
     *                                            Their terms in the house, the latest first.
     */
    private static function since(Collection $terms): string
    {
        $start = $terms->first()->entered_house;
        foreach ($terms->skip(1) as $earlier) {
            if (Carbon::parse($earlier->left_house)->diffInDays(Carbon::parse($start)) > ServiceHistory::UNREMARKED_DAYS) {
                break;
            }
            $start = $earlier->entered_house;
        }
        $date = Carbon::parse($start);

        return $date->year === 1000 ? 'Unconfirmed' : $date->format(MemberProfile::LONG_DATE);
    }

    /**
     * When a member last spoke in the house. Our debates may not go back to when they did.
     *
     * @param  Collection<int, stdClass>  $terms
     *                                            Their terms in the house.
     */
    private static function spoke(Collection $terms): string
    {
        $latest = $terms->max('spoke');

        return $latest === null ? 'Not in the debates we have' : Carbon::parse($latest)->format(MemberProfile::LONG_DATE);
    }

    /**
     * What the house calls the area a member is elected for.
     */
    private static function areaLabel(StateChamber $chamber): string
    {
        return $chamber->state() === State::Victoria && $chamber->isUpperHouse() ? 'Region' : 'Electorate';
    }

    /**
     * Whether the whole state elects every member of the house together.
     */
    private static function isStatewide(StateChamber $chamber): bool
    {
        return $chamber->isUpperHouse() && in_array($chamber->state(), [State::NewSouthWales, State::WesternAustralia, State::SouthAustralia], true);
    }
}
