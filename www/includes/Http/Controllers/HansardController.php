<?php

namespace OpenAustralia\TWFY\Http\Controllers;

use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use OpenAustralia\TWFY\Debates\DebatesHouse;
use OpenAustralia\TWFY\Debates\ExpectedSittings;
use OpenAustralia\TWFY\Debates\SittingYear;
use OpenAustralia\TWFY\Http\Requests\SittingWeekRequest;

/**
 * The federal Parliament's sitting days, a year at a time: the House of Representatives and the Senate together.
 */
class HansardController {

    /**
     * A year of sitting days, both houses together, or one house when the address names it.
     *
     * Links that ask for a week as ?week=, or a day as ?d= as old links do, go to that day's month in its year.
     */
    public function year(SittingWeekRequest $request): View|RedirectResponse {
        $houses = DebatesHouse::federal();
        $only = $request->house($houses);

        $date = $request->week() ?? $request->day();
        if ($date) {
            return redirect()->to(route('hansard', array_filter(['house' => $only?->key, 'year' => $date->year])) . '#' . $date->format('F'), 301);
        }

        return $this->page($only, $request->year());
    }

    /**
     * A year of sitting days, for both houses or one.
     *
     * @param \OpenAustralia\TWFY\Debates\DebatesHouse|null $only
     *   The one house to show, or null for both.
     * @param int|null $year
     *   The year, or null for the latest with a sitting.
     */
    public function page(?DebatesHouse $only, ?int $year): View {
        $houses = DebatesHouse::federal();
        $year = SittingYear::of($houses, $only, $year, ExpectedSittings::federal());
        $title = 'Parliament debates in ' . $year->year . ', in ' . ($only ? 'the ' . $only->name : 'the House of Representatives and the Senate');

        return view('debates.year', [
            'page' => 'hansard',
            'metadata' => ['subtitle' => e($title)],
            'title' => $title,
            'houses' => $houses,
            'only' => $only,
            'year' => $year,
        ]);
    }

}
