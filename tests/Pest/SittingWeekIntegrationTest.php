<?php

/**
 * @file
 * A week of a parliament's debates, for New South Wales. The people and debates are made up.
 */

require_once __DIR__ . '/../bootstrap.php';

use Illuminate\Support\Carbon;
use OpenAustralia\TWFY\Debates\DebatesHouse;
use OpenAustralia\TWFY\Debates\ExpectedSittings;
use OpenAustralia\TWFY\Debates\SittingWeek;
use OpenAustralia\TWFY\Models\Epobject;
use OpenAustralia\TWFY\Models\Hansard;
use OpenAustralia\TWFY\Models\Member;
use OpenAustralia\TWFY\NswImport\NswChamber;

uses(TransactionalTestCase::class);

/**
 * Saves one item of a day's debates, and returns its epobject_id.
 */
function week_spec_item(string $date, int $major, int $htype, string $body, int $section = 0, int $speaker = 0): int {
    static $position = 0;
    $position++;
    $text = Epobject::create(['title' => '', 'body' => $body, 'type' => 1]);
    Hansard::create([
        'epobject_id' => $text->epobject_id,
        'gid' => 'uk.org.publicwhip/' . ($major === 201 ? 'nswla' : 'nswlc') . "/$date.1.$position",
        'htype' => $htype,
        'speaker_id' => $speaker,
        'major' => $major,
        'minor' => 0,
        'section_id' => $section,
        'subsection_id' => 0,
        'hpos' => $position,
        'hdate' => $date,
        'source_url' => '',
    ]);
    return $text->epobject_id;
}

/**
 * Saves a heading and a speech under it, and returns the heading's epobject_id.
 */
function week_spec_debate(string $date, int $major, string $heading, int $speaker): int {
    $id = week_spec_item($date, $major, 10, $heading);
    week_spec_item($date, $major, 12, '<p>I agree.</p>', $id, $speaker);
    return $id;
}

beforeEach(function () {
    foreach ([[3040001, 3, 'Sam', 'Sample', 3004000], [3040012, 4, 'Bea', 'Example', 3004001]] as [$memberId, $house, $first, $last, $personId]) {
        Member::create(['member_id' => $memberId, 'house' => $house, 'first_name' => $first, 'last_name' => $last, 'constituency' => '', 'entered_house' => '2030-01-01', 'left_house' => '9999-12-31', 'person_id' => $personId]);
    }
    week_spec_item('2036-02-26', 201, 10, 'Bills');
    $this->firstBills = week_spec_debate('2036-03-04', 201, 'Bills', 3040001);
    week_spec_debate('2036-03-04', 201, 'Bills', 3040001);
    week_spec_debate('2036-03-04', 201, 'Question Time', 3040001);
    week_spec_debate('2036-03-04', 202, 'Motions', 3040012);
    week_spec_debate('2036-03-05', 201, 'Bills', 3040001);

    $this->houses = array_map(DebatesHouse::forChamber(...), NswChamber::cases());
    $this->week = SittingWeek::around($this->houses, null, null);
    $this->tuesday = $this->week->days[1];
});

describe('SittingWeek::around()', function () {
    describe('without a date', function () {
        it('shows the latest week with a sitting', function () {
            expect($this->week->start->toDateString())->toBe('2036-03-03');
        });

        it('shows every day of the week', function () {
            expect($this->week->days)->toHaveCount(7);
        });

        it('shows no houses on a day off', function () {
            expect($this->week->days[0]['houses'])->toBe([]);
        });

        it('shows each house that sat', function () {
            expect($this->tuesday['houses'])->toHaveCount(2);
        });

        it('lists each proceeding once', function () {
            expect(array_column($this->tuesday['houses'][0]['proceedings'], 'title'))->toBe(['Bills', 'Question Time']);
        });

        it('links a proceeding to its heading', function () {
            expect($this->tuesday['houses'][0]['proceedings'][0]['url'])->toBe('/states/nsw/assembly/2036-03-04#proceeding-' . $this->firstBills);
        });

        it('counts each speaker once', function () {
            expect(array_column($this->tuesday['people'], 'name'))->toBe(['Sam Sample', 'Bea Example']);
        });

        it('counts every speech', function () {
            expect($this->tuesday['speeches'])->toBe(4);
        });

        it('finds the earlier week', function () {
            expect($this->week->previous->toDateString())->toBe('2036-02-26');
        });

        it('has no later week', function () {
            expect($this->week->next)->toBeNull();
        });
    });

    describe('with a date', function () {
        it('shows the week holding it', function () {
            expect(SittingWeek::around($this->houses, null, Carbon::parse('2036-02-28'))->start->toDateString())->toBe('2036-02-25');
        });
    });

    describe('with one house', function () {
        beforeEach(function () {
            $this->council = SittingWeek::around($this->houses, $this->houses[1], Carbon::parse('2036-03-04'));
        });

        it('shows only that house', function () {
            expect($this->council->days[1]['houses'][0]['house']->key)->toBe('council');
        });

        it('says another house sat', function () {
            expect($this->council->days[2]['sat'][0]->key)->toBe('assembly');
        });

        it('leaves out the other house\'s day', function () {
            expect($this->council->days[2]['houses'])->toBe([]);
        });
    });

    describe('for its calendar', function () {
        it('starts at the month before', function () {
            expect($this->week->months[0]->toDateString())->toBe('2036-02-01');
        });

        it('ends at the month after', function () {
            expect($this->week->months[2]->toDateString())->toBe('2036-04-01');
        });

        it('marks both houses sitting', function () {
            expect(count($this->week->calendar['2036-03-04']))->toBe(2);
        });

        it('expects no days unless told', function () {
            expect($this->week->expected)->toBeEmpty();
        });
    });

    describe('with expected sittings', function () {
        it('lists the days not loaded', function () {
            $expected = new ExpectedSittings([['2036-01-01', '2036-02-29'], ['2036-03-07', '2036-12-31']]);

            expect(SittingWeek::around($this->houses, null, null, $expected)->expected->all())->toBe(['2036-03-03' => false, '2036-03-06' => false]);
        });
    });

    describe('with nothing loaded', function () {
        it('has no week', function () {
            $nowhere = new DebatesHouse('nowhere', 'Nowhere', 'Nowhere', false, 999, fn (): string => '', fn (): string => '', fn (): string => '');

            expect(SittingWeek::around([$nowhere], null, null))->toBeNull();
        });
    });
});
