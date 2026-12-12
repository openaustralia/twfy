<?php

namespace OpenAustralia\TWFY\Http\Controllers;

use Illuminate\Contracts\View\View;
use OpenAustralia\TWFY\Enums\State;
use OpenAustralia\TWFY\Http\HouseTheme;
use OpenAustralia\TWFY\Parliament\StateChamber;

/**
 * The State parliaments page. New South Wales and Victoria are the parliaments with anything loaded so far.
 */
class StatesController {

    /**
     * Every state and territory with its houses. A house of a state with debates loaded links to its debates and members.
     */
    public function index(): View {
        $states = array_map(fn (State $state): array => [
            'name' => $state->title(),
            'theme' => HouseTheme::forState($state),
            'loaded' => $state->isLoaded(),
            'houses' => $state->isLoaded()
              ? array_map(fn (StateChamber $chamber): array => [
                  'name' => $chamber->apiName(),
                  'debates' => route('states.debates', [$state->value, $chamber->slug()]),
                  'members' => route('states.members', [$state->value, $chamber->slug()]),
              ], $state->chambers())
              : array_map(fn (string $house): array => ['name' => $house, 'debates' => null, 'members' => null], $state->houses()),
        ], State::cases());

        return view('states.index', ['page' => 'states', 'states' => $states]);
    }

}
