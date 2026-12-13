<?php

/**
 * @file
 * Lookups that mean federal members must not return state members, who share the member table and some electorate
 * names. Uses fictional members.
 */

require_once __DIR__ . '/../bootstrap.php';
require_once __DIR__ . '/Support/MemberFixtures.php';

use OpenAustralia\TWFY\Enums\House;
use OpenAustralia\TWFY\Models\Member;

uses(TransactionalTestCase::class);

beforeEach(function () {
    // The same electorate name in a federal and a state parliament, as with Newcastle.
    $this->federal = MemberFixtures::term(97201, ['person_id' => 97201, 'first_name' => 'Fern', 'constituency' => 'Testville']);
    $this->state = MemberFixtures::term(3997202, ['person_id' => 3997202, 'house' => 3, 'first_name' => 'Sam', 'constituency' => 'Testville', 'left_house' => '9999-12-31']);
});

describe('Member::federal()', function () {
    it('finds federal terms', function () {
        expect(Member::federal()->where('constituency', 'Testville')->pluck('member_id')->all())->toContain(97201);
    });

    it('leaves out state terms', function () {
        expect(Member::federal()->where('constituency', 'Testville')->pluck('member_id')->all())->not->toContain(3997202);
    });

    it('includes the Senate', function () {
        MemberFixtures::term(97203, ['house' => 2, 'constituency' => 'Testland']);

        expect(Member::federal()->where('constituency', 'Testland')->count())->toBe(1);
    });
});

describe('Member::latestInElectorate()', function () {
    describe('with a state member and a federal member for the name', function () {
        it('gives the federal member', function () {
            expect(Member::latestInElectorate('Testville')?->member_id)->toBe(97201);
        });

        it('gives the federal member for a house', function () {
            expect(Member::latestInElectorate('Testville', House::Representatives)?->member_id)->toBe(97201);
        });
    });

    describe('with only a state member for the name', function () {
        it('gives no one', function () {
            $this->federal->delete();

            expect(Member::latestInElectorate('Testville'))->toBeNull();
        });
    });
});

describe('MEMBER::constituency_to_person_id()', function () {
    beforeEach(function () {
        $this->personFor = fn (string $electorate): int|false => (new \MEMBER(['person_id' => 97201]))->constituency_to_person_id($electorate);
    });

    describe('with a state member and a federal member for the name', function () {
        it('gives the federal person', function () {
            expect(($this->personFor)('Testville'))->toBe(97201);
        });
    });

    describe('when the federal member has left', function () {
        it('still gives the federal person, not the state one', function () {
            $this->federal->update(['left_house' => '2025-05-03', 'left_reason' => 'general_election']);

            expect(($this->personFor)('Testville'))->toBe(97201);
        });
    });

    describe('with only a state member for the name', function () {
        it('finds no one', function () {
            $this->federal->delete();

            expect(($this->personFor)('Testville'))->toBeFalse();
        });
    });
});
