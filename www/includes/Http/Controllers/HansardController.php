<?php

namespace OpenAustralia\TWFY\Http\Controllers;

use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use OpenAustralia\TWFY\Debates\DebatesHouse;
use OpenAustralia\TWFY\Debates\ExpectedSittings;
use OpenAustralia\TWFY\Debates\SittingWeek;
use OpenAustralia\TWFY\Http\Requests\SittingWeekRequest;

/**
 * The federal Parliament's debates, a week at a time: the House of Representatives and the Senate together.
 */
class HansardController {

    /**
     * A week of debates, both houses together, or one house when the address names it.
     *
     * Old links ask for a day as ?d=, so those go to the week holding it.
     */
    public function week(SittingWeekRequest $request): View|RedirectResponse {
        if ($request->filled('d') && !$request->filled('week')) {
            return redirect()->route('hansard', ['week' => $request->query('d')], 301);
        }
        $houses = DebatesHouse::federal();
        $only = $request->house($houses);

        $opened = $request->week();
        $week = SittingWeek::around($houses, $only, $opened, ExpectedSittings::federal());
        $title = $week?->title('Parliament', $only ? [$only] : $houses) ?? 'Parliament debates';

        return view('debates.week', [
            'page' => 'hansard',
            'metadata' => ['subtitle' => e($title)],
            'title' => $title,
            'houses' => $houses,
            'only' => $only,
            'week' => $week,
            'opened' => $opened,
        ]);
    }

}
