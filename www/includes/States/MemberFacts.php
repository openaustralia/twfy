<?php

namespace OpenAustralia\TWFY\States;

use Illuminate\Database\Eloquent\Collection as Members;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use OpenAustralia\TWFY\Enums\State;
use OpenAustralia\TWFY\Models\Hansard;
use OpenAustralia\TWFY\Models\Member;
use OpenAustralia\TWFY\Parliament\MemberProfile;
use OpenAustralia\TWFY\Parliament\ServiceHistory;
use OpenAustralia\TWFY\Parliament\StateChamber;
use stdClass;

/**
 * What the State and territory parliaments page says about each sitting member when their face is chosen.
 */
final class MemberFacts
{
    /**
     * Each member's facts, as labels and values in the order to show them. A fact that is not recorded is left out.
     *
     * @param  StateChamber  $chamber
     *                                 The house.
     * @param  Members<int, Member>  $members
     *                                         Its sitting members.
     * @param  bool  $hasDebates
     *                            Whether any of the house's debates are loaded.
     * @return array<int, array<string, string>>
     *                                           The facts, by person_id.
     */
    public static function in(StateChamber $chamber, Members $members, bool $hasDebates): array
    {
        // Looking up each term's latest speech by its own index is much quicker than grouping every speech.
        $terms = Member::inHouse($chamber)
            ->whereIn('person_id', $members->pluck('person_id'))
            ->orderByDesc('entered_house')
            ->select(['person_id', 'entered_house', 'left_house'])
            ->selectSub(Hansard::selectRaw('MAX(hdate)')->whereColumn('speaker_id', 'member.member_id'), 'spoke')
            ->toBase()
            ->get()
            ->groupBy('person_id');

        return $members->mapWithKeys(fn (Member $member): array => [$member->person_id => array_filter([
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
