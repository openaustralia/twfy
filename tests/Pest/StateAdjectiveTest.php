<?php

/**
 * @file
 * The word each state and territory gives its parliament's chambers.
 */

use OpenAustralia\TWFY\Enums\State;

describe('State::adjective()', function () {
    it('names its chambers', function (State $state, string $adjective) {
        expect($state->adjective())->toBe($adjective);
    })->with([
        'New South Wales' => [State::NewSouthWales, 'New South Wales'],
        'Victoria' => [State::Victoria, 'Victorian'],
        'Queensland' => [State::Queensland, 'Queensland'],
        'Western Australia' => [State::WesternAustralia, 'Western Australian'],
        'South Australia' => [State::SouthAustralia, 'South Australian'],
        'Tasmania' => [State::Tasmania, 'Tasmanian'],
        'ACT' => [State::AustralianCapitalTerritory, 'ACT'],
        'Northern Territory' => [State::NorthernTerritory, 'Northern Territory'],
    ]);
});
