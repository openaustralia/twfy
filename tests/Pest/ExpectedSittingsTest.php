<?php

/**
 * @file
 * The days a parliament was expected to sit, from a made-up list of recesses.
 */

require_once __DIR__ . '/../../vendor/autoload.php';

use Illuminate\Support\Carbon;
use OpenAustralia\TWFY\Debates\ExpectedSittings;

describe('ExpectedSittings::on()', function () {
    beforeEach(function () {
        $this->expected = new ExpectedSittings([['2036-02-01', '2036-03-01'], ['2036-03-07', '2036-03-31']]);
    });

    it('expects a weekday between recesses', function () {
        expect($this->expected->on(Carbon::parse('2036-03-04')))->toBeTrue();
    });

    it('does not expect a day in recess', function (string $day) {
        expect($this->expected->on(Carbon::parse($day)))->toBeFalse();
    })->with(['first day' => '2036-02-01', 'last day' => '2036-03-31', 'middle' => '2036-03-20']);

    it('does not expect a weekend', function () {
        expect($this->expected->on(Carbon::parse('2036-03-02')))->toBeFalse();
    });

    it('does not expect a day before the list', function () {
        expect($this->expected->on(Carbon::parse('2036-01-15')))->toBeFalse();
    });

    it('does not expect a day after the list', function () {
        expect($this->expected->on(Carbon::parse('2036-04-02')))->toBeFalse();
    });

    it('expects nothing with no recesses', function () {
        expect((new ExpectedSittings([]))->on(Carbon::parse('2036-03-04')))->toBeFalse();
    });
});

describe('ExpectedSittings::after()', function () {
    it('finds the next weekday between recesses', function () {
        expect((new ExpectedSittings([['2036-02-01', '2036-03-01'], ['2036-03-07', '2036-03-31']]))->after(Carbon::parse('2036-01-10'))->toDateString())->toBe('2036-03-03');
    });

    it('finds nothing after the list', function () {
        expect((new ExpectedSittings([['2036-02-01', '2036-03-01'], ['2036-03-07', '2036-03-31']]))->after(Carbon::parse('2036-03-06')))->toBeNull();
    });
});

describe('ExpectedSittings::before()', function () {
    it('finds the last weekday between recesses', function () {
        expect((new ExpectedSittings([['2036-02-01', '2036-03-01'], ['2036-03-07', '2036-03-31']]))->before(Carbon::parse('2036-05-01'))->toDateString())->toBe('2036-03-06');
    });
});
