<?php

namespace OpenAustralia\TWFY\Http\Controllers;

use Illuminate\Contracts\View\View;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use OpenAustralia\TWFY\Debates\DebatesHouse;
use OpenAustralia\TWFY\Enums\State;
use OpenAustralia\TWFY\Http\HouseTheme;
use OpenAustralia\TWFY\Models\Hansard;
use OpenAustralia\TWFY\Models\Member;
use OpenAustralia\TWFY\Parliament\StateChamber;
use OpenAustralia\TWFY\States\LatestChange;
use OpenAustralia\TWFY\States\MemberFacts;

/**
 * The State and territory parliaments page.
 */
class StatesController
{
    /**
     * Every state and territory with its houses and the people who sit in them.
     */
    public function index(): View
    {
        $chambers = collect(State::cases())->flatMap(fn (State $state): array => $state->chambers())->all();
        $members = Member::sittingByHouse($chambers);
        $facts = MemberFacts::load($chambers, $members);
        $changes = LatestChange::byHouse($chambers);
        // Every house in Hansard, as limiting this to the state ones stops MySQL skipping through the index.
        $sittings = Hansard::groupBy('major')->selectRaw('major, MAX(hdate) AS latest')->pluck('latest', 'major');

        $states = array_map(function (State $state) use ($members, $facts, $changes, $sittings): array {
            $houses = $this->houses($state, $members, $facts, $changes, $sittings);

            return [
                'state' => $state,
                'theme' => HouseTheme::forState($state),
                'calendar' => array_filter(array_column($houses, 'sitting')) ? route('hansard', ['state' => $state->value], false) : null,
                'houses' => $houses,
            ];
        }, State::cases());

        return view('states.index', ['page' => 'states', 'states' => $states]);
    }

    /**
     * A state's houses, each with its sitting members, last change and last sitting day.
     *
     * @param  Collection<int, Collection<int, Member>>  $members
     *                                                             Each house's sitting members, by house number.
     * @param  Collection<int, LatestChange>  $changes
     *                                                  Each house's last change, by house number.
     * @param  Collection<int, string>  $sittings
     *                                             The last sitting day of each house, by its hansard.major.
     * @return list<array{name: string, upper: bool|null, members: Collection<int, Member>, facts: array<int, array<string, string>>, url: string|null, change: LatestChange|null, sitting: array{date: Carbon, url: string}|null}>
     *                                                                                                                                                                                                                              The houses, the lower house first. upper is null for a parliament's only house.
     */
    private function houses(State $state, Collection $members, MemberFacts $facts, Collection $changes, Collection $sittings): array
    {
        if (! $state->isLoaded()) {
            return array_map(fn (string $name): array => ['name' => $name, 'upper' => null, 'members' => collect(), 'facts' => [], 'url' => null, 'change' => null, 'sitting' => null], $state->houses());
        }

        return array_map(function (StateChamber $chamber) use ($state, $members, $facts, $changes, $sittings): array {
            $latest = $state->hasDebates() && isset($sittings[$chamber->major()]) ? Carbon::parse($sittings[$chamber->major()]) : null;

            // Shortest name first, for fun. Names of the same length stay in order of last name.
            $sitting = $members->get($chamber->number(), collect())->sortBy(fn (Member $member): int => mb_strlen($member->full_name))->values();

            return [
                'name' => $chamber->apiName(),
                'upper' => count($state->chambers()) === 1 ? null : $chamber->isUpperHouse(),
                'members' => $sitting,
                'facts' => $facts->in($chamber, $latest !== null),
                'url' => route('states.members', [$state->value, $chamber->slug()], false),
                'change' => $changes->get($chamber->number()),
                'sitting' => $latest ? ['date' => $latest, 'url' => DebatesHouse::forChamber($chamber)->dayUrl($latest)] : null,
            ];
        }, $state->chambers());
    }
}
