<?php

namespace OpenAustralia\TWFY\Http\Controllers;

use Illuminate\Contracts\View\View;
use OpenAustralia\TWFY\Debates\DebatesHouse;
use OpenAustralia\TWFY\Enums\State;
use OpenAustralia\TWFY\Features\UserFeatures;
use OpenAustralia\TWFY\Http\Requests\SittingWeekRequest;
use OpenAustralia\TWFY\Models\DebateTheme;

/**
 * The debate themes page, for the federal houses or a state's parliament, picked as on the debates page.
 */
class ThemesController {

    /**
     * Each chosen house's themes from the latest month that has any.
     */
    public function index(SittingWeekRequest $request): View {
        $state = $request->state();
        $houses = $state ? array_map(DebatesHouse::forChamber(...), $state->chambers()) : DebatesHouse::federal();
        $only = $request->house($houses);

        $shown = array_map(function (DebatesHouse $house): array {
            $month = DebateTheme::query()->where('major', $house->major)->max('month');
            return [
                'name' => $house->name,
                'month' => $month,
                'themes' => $month === null ? [] : DebateTheme::query()
                  ->where('major', $house->major)
                  ->whereDate('month', $month)
                  ->orderBy('rank')
                  ->get()
                  ->all(),
            ];
        }, $only ? [$only] : $houses);

        return view('themes.index', [
            'page' => 'themes',
            'houses' => $shown,
            'only' => $only,
            'state' => $state,
            'federal' => DebatesHouse::federal(),
            'states' => UserFeatures::enabledForCurrentUser(UserFeatures::STATE_PARLIAMENTS) ? collect(State::cases())->sortBy(fn (State $state): string => $state->abbreviation())->values()->all() : [],
        ]);
    }

}
