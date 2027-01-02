<?php

/**
 * @file
 * The last change in who sits in a state parliament's house. Uses fictional people.
 */

require_once __DIR__.'/../../../bootstrap.php';

use Illuminate\Support\Facades\DB;
use OpenAustralia\TWFY\Models\Member;
use OpenAustralia\TWFY\NswImport\NswChamber;
use OpenAustralia\TWFY\States\LatestChange;

uses(TransactionalTestCase::class);

/**
 * Saves a term in the NSW Legislative Assembly.
 *
 * @param  array<string, mixed>  $row
 *                                     What to set on the member row.
 */
function latest_change_spec_term(int $id, int $person, string $entered, array $row = []): void
{
    Member::create($row + [
        'member_id' => $id,
        'house' => 3,
        'first_name' => 'Sam',
        'last_name' => "Sample$person",
        'constituency' => 'Testville',
        'party' => 'Party A',
        'entered_house' => $entered,
        'left_house' => '9999-12-31',
        'left_reason' => 'still_in_office',
        'person_id' => $person,
    ]);
}

describe('LatestChange::byHouse()', function () {
    beforeEach(function () {
        Member::where('house', 3)->delete();
        $this->change = fn (): ?LatestChange => LatestChange::byHouse([NswChamber::cases()[0]])->get(3);
    });

    it('is null with no members', function () {
        expect(($this->change)())->toBeNull();
    });

    it('is null when no start is known', function () {
        latest_change_spec_term(3990011, 3999001, '1000-01-01');

        expect(($this->change)())->toBeNull();
    });

    it('leaves out a start still to come', function () {
        latest_change_spec_term(3990011, 3999001, '9000-01-01');

        expect(($this->change)())->toBeNull();
    });

    it('keeps each house to its own change', function () {
        latest_change_spec_term(3990011, 3999001, '2025-02-03');
        Member::where('house', 4)->delete();
        latest_change_spec_term(3990021, 3999002, '2025-03-04', ['house' => 4]);

        expect(LatestChange::byHouse(NswChamber::cases())->map(fn (LatestChange $change): int => $change->member->person_id)->all())
            ->toBe([3 => 3999001, 4 => 3999002]);
    });

    it('asks no more for more houses', function () {
        $count = function (array $chambers): int {
            DB::flushQueryLog();
            LatestChange::byHouse($chambers);

            return count(DB::getQueryLog());
        };
        foreach ([3, 4] as $house) {
            Member::where('house', $house)->delete();
            latest_change_spec_term(3990000 + $house, 3999000 + $house, '2025-02-03', ['house' => $house]);
        }
        DB::enableQueryLog();

        expect($count(NswChamber::cases()))->toBe($count([NswChamber::cases()[0]]));
    });

    describe('when one member joined', function () {
        it('says how, where it is recorded', function (string $reason, string $text) {
            latest_change_spec_term(3990011, 3999001, '2025-02-03', ['entered_reason' => $reason]);

            expect(($this->change)()->text)->toBe($text);
        })->with([
            ['unknown', 'joined'],
            ['by_election', 'joined after a by-election'],
            ['general_election', 'joined after an election'],
            ['appointed', 'was appointed'],
        ]);

        it('names them', function () {
            latest_change_spec_term(3990011, 3999001, '2025-02-03');

            expect(($this->change)()->member->person_id)->toBe(3999001);
        });

        it('gives the date', function () {
            latest_change_spec_term(3990011, 3999001, '2025-02-03');

            expect(($this->change)()->date->toDateString())->toBe('2025-02-03');
        });
    });

    describe('when several members joined', function () {
        beforeEach(function () {
            $this->join = function (string $reason): void {
                latest_change_spec_term(3990011, 3999001, '2025-02-03', ['entered_reason' => $reason]);
                latest_change_spec_term(3990021, 3999002, '2025-02-03', ['entered_reason' => $reason]);
            };
        });

        it('counts them', function () {
            ($this->join)('unknown');

            expect(($this->change)()->text)->toBe('2 members joined');
        });

        it('says when it was an election', function () {
            ($this->join)('general_election');

            expect(($this->change)()->text)->toBe('new term after the state election');
        });
    });

    describe('when a member left', function () {
        it('says so', function (string $reason, string $text) {
            latest_change_spec_term(3990011, 3999001, '2023-02-03', ['left_house' => '2025-02-03', 'left_reason' => $reason]);

            expect(($this->change)()->text)->toBe($text);
        })->with([['resigned', 'left'], ['unknown', 'left'], ['died', 'died']]);
    });

    describe('when a member\'s term follows their last', function () {
        beforeEach(function () {
            latest_change_spec_term(3990011, 3999001, '2023-02-03', ['left_house' => '2025-02-03', 'left_reason' => 'changed_party']);
        });

        it('says which parties they changed', function (string $entered) {
            latest_change_spec_term(3990012, 3999001, $entered, ['party' => 'Independent']);

            expect(($this->change)()->text)->toBe('changed party, from Party A to Independent');
        })->with(['the same day' => '2025-02-03', 'the next day' => '2025-02-04']);

        it('counts them when several changed', function () {
            latest_change_spec_term(3990012, 3999001, '2025-02-04', ['party' => 'Independent']);
            latest_change_spec_term(3990021, 3999002, '2023-02-03', ['left_house' => '2025-02-03', 'left_reason' => 'changed_party']);
            latest_change_spec_term(3990022, 3999002, '2025-02-04', ['party' => 'Party B']);

            expect(($this->change)()->text)->toBe('2 members changed party');
        });

        it('looks further back in the same party', function () {
            latest_change_spec_term(3990012, 3999001, '2025-02-04');

            expect(($this->change)()->date->toDateString())->toBe('2023-02-03');
        });
    });
});
