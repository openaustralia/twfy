<?php

namespace OpenAustralia\TWFY\Http\Controllers;

use Illuminate\Contracts\View\View;
use OpenAustralia\TWFY\Debates\DebatesHouse;
use OpenAustralia\TWFY\Models\DebateTheme;

/**
 * The debate themes page.
 */
class ThemesController {

    /**
     * Each federal house's themes from the latest month that has any.
     */
    public function index(): View {
        $houses = array_map(function (DebatesHouse $house): array {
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
        }, DebatesHouse::federal());

        return view('themes.index', ['page' => 'themes', 'houses' => $houses]);
    }

}
