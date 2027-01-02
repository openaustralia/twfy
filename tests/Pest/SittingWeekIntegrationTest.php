<?php

/**
 * @file
 * The calendar around a week of a parliament's debates, for New South Wales. The debates are made up.
 */

require_once __DIR__.'/../bootstrap.php';

use Illuminate\Support\Carbon;
use OpenAustralia\TWFY\Debates\DebatesHouse;
use OpenAustralia\TWFY\Debates\ExpectedSittings;
use OpenAustralia\TWFY\Debates\SittingWeek;
use OpenAustralia\TWFY\Models\Epobject;
use OpenAustralia\TWFY\Models\Hansard;
use OpenAustralia\TWFY\NswImport\NswChamber;

uses(TransactionalTestCase::class);

/**
 * Saves a heading, so its house sat that day.
 */
function week_spec_sitting(string $date, int $major): void
{
    $text = Epobject::create(['title' => '', 'body' => 'Bills', 'type' => 1]);
    Hansard::create([
        'epobject_id' => $text->epobject_id,
        'gid' => 'uk.org.publicwhip/'.($major === 201 ? 'nswla' : 'nswlc')."/$date.1.1",
        'htype' => 10,
        'speaker_id' => 0,
        'major' => $major,
        'minor' => 0,
        'section_id' => 0,
        'subsection_id' => 0,
        'hpos' => 1,
        'hdate' => $date,
        'source_url' => '',
    ]);
}

beforeEach(function () {
    week_spec_sitting('2036-02-26', 201);
    week_spec_sitting('2036-03-04', 201);
    week_spec_sitting('2036-03-04', 202);
    week_spec_sitting('2036-03-05', 201);

    $this->houses = array_map(DebatesHouse::forChamber(...), NswChamber::cases());
    $this->day = Carbon::parse('2036-03-04');
    $this->week = SittingWeek::calendarAround($this->houses, null, $this->day);
});

describe('SittingWeek::calendarAround()', function () {
    it('starts at the month before', function () {
        expect($this->week->months[0]->toDateString())->toBe('2036-02-01');
    });

    it('ends at the month after', function () {
        expect($this->week->months[2]->toDateString())->toBe('2036-04-01');
    });

    it('marks both houses sitting', function () {
        expect(count($this->week->calendar['2036-03-04']))->toBe(2);
    });

    it('finds the last sitting day before the month', function () {
        expect($this->week->previousMonth->toDateString())->toBe('2036-02-26');
    });

    it('expects no days unless told', function () {
        expect($this->week->expected)->toBeEmpty();
    });

    describe('with one house', function () {
        it('leaves out the days only the other house sat', function () {
            expect(SittingWeek::calendarAround($this->houses, $this->houses[1], $this->day)->calendar->keys()->all())->toBe(['2036-03-04']);
        });
    });

    describe('with expected sittings', function () {
        it('lists the days not loaded', function () {
            $expected = new ExpectedSittings([['2036-01-01', '2036-02-29'], ['2036-03-07', '2036-12-31']]);

            expect(SittingWeek::calendarAround($this->houses, null, $this->day, $expected)->expected->all())->toBe(['2036-03-03' => false, '2036-03-06' => false]);
        });
    });
});
