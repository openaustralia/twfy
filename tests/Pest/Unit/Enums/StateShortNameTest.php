<?php

/**
 * @file
 * The short names of the states.
 */

require_once __DIR__.'/../../../bootstrap.php';

use OpenAustralia\TWFY\Enums\State;

describe('State::shortName()', function () {
    it('gives the name people use', function (State $state, string $name) {
        expect($state->shortName())->toBe($name);
    })->with([
        'New South Wales' => [State::NewSouthWales, 'NSW'],
        'Victoria' => [State::Victoria, 'Vic'],
        'Queensland' => [State::Queensland, 'Qld'],
        'Tasmania' => [State::Tasmania, 'Tas'],
        'South Australia' => [State::SouthAustralia, 'SA'],
    ]);
});
