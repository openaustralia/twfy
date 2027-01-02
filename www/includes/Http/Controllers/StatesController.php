<?php

namespace OpenAustralia\TWFY\Http\Controllers;

use Illuminate\Contracts\View\View;
use OpenAustralia\TWFY\Enums\State;
use OpenAustralia\TWFY\Http\HouseTheme;
use OpenAustralia\TWFY\Models\Hansard;
use OpenAustralia\TWFY\Parliament\StateChamber;

/**
 * The State parliaments page.
 */
class StatesController
{
    /**
     * Every state and territory with its houses.
     */
    public function index(): View
    {
        $states = array_map(fn (State $state): array => [
            'state' => $state,
            'name' => $state->title(),
            'id' => $state->value,
            'flag' => $state->flagUrl(),
            'theme' => HouseTheme::forState($state),
            'loaded' => $state->isLoaded(),
            'blocked' => $state->blockedReason(),
            'manual' => $state->manualReason(),
            'houses' => $this->houses($state),
        ], State::cases());

        return view('states.index', ['page' => 'states', 'states' => $states]);
    }

    /**
     * A state's houses, each with links to its debates and members where available.
     *
     * @return list<array{name: string, upper: bool|null, debates: string|null, members: string|null}>
     *                                                                                                 The houses, lower house first.
     */
    private function houses(State $state): array
    {
        if ($state->isLoaded()) {
            return array_map(fn (StateChamber $chamber): array => [
                'name' => $chamber->apiName(),
                'upper' => $chamber->isUpperHouse(),
                'debates' => ! $state->hasDebates() || ($state === State::WesternAustralia && ! Hansard::where('major', $chamber->major())->exists())
                  ? null : route('hansard', ['state' => $state->value, 'house' => $chamber->slug()]),
                'members' => route('states.members', [$state->value, $chamber->slug()]),
            ], $state->chambers());
        }

        return array_map(fn (string $house, int $index): array => [
            'name' => $house,
            // The lower house comes first, and a parliament with one house has neither.
            'upper' => count($state->houses()) === 2 ? $index === 1 : null,
            'debates' => null,
            'members' => null,
        ], $state->houses(), array_keys($state->houses()));
    }
}
