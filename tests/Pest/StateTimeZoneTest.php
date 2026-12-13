<?php

use OpenAustralia\TWFY\Enums\State;

describe('State::timeZone()', function () {
    it('gives each state its own time zone', function (State $state, string $zone) {
        expect($state->timeZone())->toBe($zone);
    })->with([
        'New South Wales' => [State::NewSouthWales, 'Australia/Sydney'],
        'South Australia' => [State::SouthAustralia, 'Australia/Adelaide'],
        'Northern Territory' => [State::NorthernTerritory, 'Australia/Darwin'],
    ]);

    it('names a zone PHP knows for every state', function (State $state) {
        expect(in_array($state->timeZone(), \DateTimeZone::listIdentifiers(), true))->toBeTrue();
    })->with(State::cases());
});
