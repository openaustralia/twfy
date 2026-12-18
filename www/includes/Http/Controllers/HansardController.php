<?php

namespace OpenAustralia\TWFY\Http\Controllers;

use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use OpenAustralia\TWFY\Debates\DebatesHouse;
use OpenAustralia\TWFY\Debates\ExpectedSittings;
use OpenAustralia\TWFY\Debates\SittingYear;
use OpenAustralia\TWFY\Enums\State;
use OpenAustralia\TWFY\Features\UserFeatures;
use OpenAustralia\TWFY\Http\Requests\SittingWeekRequest;

/**
 * Sitting days a year at a time: the House of Representatives and the Senate together, or a state's or territory's
 * parliament when the address names one.
 */
class HansardController {

    /**
     * A year of sitting days, both houses together, or one house when the address names it.
     *
     * Links that ask for a week as ?week=, or a day as ?d= as old links do, go to that day's month in its year.
     */
    public function year(SittingWeekRequest $request): View|RedirectResponse {
        $state = $request->state();
        $only = $request->house($state ? array_map(DebatesHouse::forChamber(...), $state->chambers()) : DebatesHouse::federal());

        $date = $request->week() ?? $request->day();
        if ($date) {
            return redirect()->to(route('hansard', array_filter(['state' => $state?->value, 'house' => $only?->key, 'year' => $date->year])) . '#' . $date->format('F'), 301);
        }

        return $this->page($only, $request->year(), $state);
    }

    /**
     * A year of sitting days, for both houses or one.
     *
     * @param \OpenAustralia\TWFY\Debates\DebatesHouse|null $only
     *   The one house to show, or null for both.
     * @param int|null $year
     *   The year, or null for the latest with a sitting.
     * @param \OpenAustralia\TWFY\Enums\State|null $state
     *   The state or territory whose parliament to show, or null for the federal one.
     */
    public function page(?DebatesHouse $only, ?int $year, ?State $state = null): View {
        $houses = $state ? array_map(DebatesHouse::forChamber(...), $state->chambers()) : DebatesHouse::federal();
        $year = SittingYear::of($houses, $only, $year, $state ? null : ExpectedSittings::federal());
        $title = $state
          ? $state->parliamentName() . ' debates in ' . $year->year . ($only ? ', in the ' . $only->name : '')
          : 'Parliament debates in ' . $year->year . ', in ' . ($only ? 'the ' . $only->name : 'the House of Representatives and the Senate');

        return view('debates.year', [
            'page' => 'hansard',
            'metadata' => ['subtitle' => e($title)],
            'title' => $title,
            'houses' => $houses,
            'only' => $only,
            'year' => $year,
            'federal' => DebatesHouse::federal(),
            'state' => $state,
            'states' => UserFeatures::enabledForCurrentUser(UserFeatures::STATE_PARLIAMENTS) ? collect(State::cases())->sortBy(fn (State $state): string => $state->abbreviation())->values()->all() : [],
        ]);
    }

}
