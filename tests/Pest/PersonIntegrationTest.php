<?php

/**
 * @file
 * Finding a person and reading their terms. Uses fictional members.
 */

require_once __DIR__ . '/../bootstrap.php';
require_once __DIR__ . '/Support/MemberFixtures.php';

use Illuminate\Support\Facades\DB;
use OpenAustralia\TWFY\Enums\House;
use OpenAustralia\TWFY\Enums\State;
use OpenAustralia\TWFY\Features\UserFeatures;
use OpenAustralia\TWFY\Models\Member;
use OpenAustralia\TWFY\Parliament\Person;

uses(TransactionalTestCase::class);

/**
 * Adds a term for a fictional person.
 *
 * @param int $member
 *   The member id.
 * @param array<string, int|string> $overrides
 *   Columns to change.
 */
function person_term(int $member, array $overrides = []): Member {
    return MemberFixtures::term($member, $overrides + ['person_id' => 97201, 'house' => 2, 'first_name' => 'Kim', 'last_name' => 'Specimen', 'constituency' => 'Tasmania', 'entered_house' => '2022-07-01']);
}

/**
 * The ids of the people found by name.
 *
 * @return list<int>
 *   Person ids, in order.
 */
function person_ids_named(House $house, string $name, ?string $constituency = null): array {
    return Person::termsNamed($house, $name, $constituency)->pluck('person_id')->all();
}

beforeEach(function () {
    // A Representative who changed party, then moved to the Senate.
    person_term(97201, ['house' => 1, 'constituency' => 'Testville', 'party' => 'First Party', 'entered_house' => '2013-09-07', 'left_house' => '2016-05-09', 'left_reason' => 'changed_party']);
    person_term(97202, ['house' => 1, 'constituency' => 'Testville', 'entered_house' => '2016-05-09', 'left_house' => '2019-04-11', 'left_reason' => 'resigned']);
    person_term(97203);
});

describe('Person::findMany()', function () {
    beforeEach(function () {
        person_term(97204, ['person_id' => 97210, 'first_name' => 'Lee']);
    });

    it('finds each person by id', function () {
        expect(Person::findMany([97201, 97210])->keys()->all())->toBe([97201, 97210]);
    });

    it('leaves out an id nobody has', function () {
        expect(Person::findMany([97201, 97299])->keys()->all())->toBe([97201]);
    });

    it('finds nobody for no ids', function () {
        expect(Person::findMany([])->isEmpty())->toBeTrue();
    });

    it('gives all their terms, latest first', function () {
        expect(Person::findMany([97201, 97210])->get(97201)->terms->pluck('member_id')->all())->toBe([97203, 97202, 97201]);
    });

    it('asks the database once', function () {
        DB::flushQueryLog();
        DB::enableQueryLog();
        Person::findMany([97201, 97210, 97299]);

        expect(count(DB::getQueryLog()))->toBe(1);
    });
});

describe('Person::find()', function () {
    describe('with an unknown id', function () {
        it('finds nobody', function () {
            expect(Person::find(97299))->toBeNull();
        });
    });
});

describe('Person::latest()', function () {
    it('is the term that ends last', function () {
        expect(Person::find(97201)->latest()->member_id)->toBe(97203);
    });
});

describe('Person::houses()', function () {
    it('lists each house, latest first', function () {
        expect(Person::find(97201)->houses())->toBe([House::Senate, House::Representatives]);
    });
});

describe('Person::latestTerm()', function () {
    it('is the last term in that house', function () {
        expect(Person::find(97201)->latestTerm(House::Representatives)->member_id)->toBe(97202);
    });
});

describe('Person::firstTerm()', function () {
    it('is the first term in that house', function () {
        expect(Person::find(97201)->firstTerm(House::Representatives)->member_id)->toBe(97201);
    });
});

describe('Person::sitsIn()', function () {
    dataset('seats', [
        'their current house' => [House::Senate, true],
        'a house they left' => [House::Representatives, false],
    ]);

    it('says whether they sit there now', function (House $house, bool $expected) {
        expect(Person::find(97201)->sitsIn($house))->toBe($expected);
    })->with('seats');
});

describe('Person::termsNamed()', function () {
    it('ignores the case of the name', function () {
        expect(person_ids_named(House::Senate, 'kim specimen', 'tasmania'))->toBe([97201]);
    });

    describe('with another state', function () {
        it('finds nobody', function () {
            expect(person_ids_named(House::Senate, 'kim specimen', 'victoria'))->toBe([]);
        });
    });

    describe('with one word', function () {
        it('finds nobody', function () {
            expect(person_ids_named(House::Senate, 'specimen'))->toBe([]);
        });
    });

    dataset('three word names', [
        'a two word first name' => ['Mary Jo', 'Specimen'],
        'a two word last name' => ['Mary', 'Jo Specimen'],
    ]);

    describe('with three words', function () {
        it('tries both ways to split them', function (string $first, string $last) {
            person_term(97210, ['person_id' => 97210, 'first_name' => $first, 'last_name' => $last]);

            expect(person_ids_named(House::Senate, 'mary jo specimen'))->toBe([97210]);
        })->with('three word names');
    });

    describe('with two people of one name', function () {
        it('puts the latest to leave first', function () {
            person_term(97220, ['person_id' => 97220, 'left_house' => '2001-06-30', 'entered_house' => '1996-07-01']);

            expect(person_ids_named(House::Senate, 'kim specimen'))->toBe([97201, 97220]);
        });
    });
});

describe('Member party_name', function () {
    dataset('parties', [
        'a party' => ['Example Party', 'Example Party'],
        'a presiding officer' => ['DPRES', 'Deputy President'],
    ]);

    it('puts the party in words', function (string $code, string $name) {
        expect((new Member(['party' => $code]))->party_name)->toBe($name);
    })->with('parties');
});

describe('Person::inParliament()', function () {
    beforeEach(function () {
        // A Representative who later sat in the New South Wales Assembly.
        person_term(97301, ['person_id' => 97300, 'house' => 1, 'constituency' => 'Testville', 'entered_house' => '2007-11-24', 'left_house' => '2013-09-07']);
        person_term(97302, ['person_id' => 97300, 'house' => 3, 'constituency' => 'Exampleton', 'entered_house' => '2015-03-28']);
        $this->person = Person::find(97300);
    });

    it('heads a federal view with the federal term', function () {
        expect($this->person->inParliament(null)->latest()->member_id)->toBe(97301);
    });

    it('heads a state view with the state term', function () {
        expect($this->person->inParliament(State::NewSouthWales)->latest()->member_id)->toBe(97302);
    });

    it('leaves the whole person with the latest term of all', function () {
        expect($this->person->latest()->member_id)->toBe(97302);
    });

    it('is null for a parliament they never sat in', function () {
        expect($this->person->inParliament(State::Victoria))->toBeNull();
    });

    describe('with a term in an unknown house', function () {
        beforeEach(function () {
            person_term(97303, ['person_id' => 97300, 'house' => 99, 'constituency' => 'Nowhere', 'entered_house' => '2020-01-01']);
            $this->person = Person::find(97300);
        });

        it('leaves that term out', function () {
            expect($this->person->inParliament(null)->latest()->member_id)->toBe(97301);
        });
    });
});

describe('Person::findVisible()', function () {
    beforeEach(function () {
        person_term(97301, ['person_id' => 97300, 'house' => 1, 'constituency' => 'Testville', 'entered_house' => '2007-11-24', 'left_house' => '2013-09-07']);
        person_term(97302, ['person_id' => 97300, 'house' => 3, 'constituency' => 'Exampleton', 'entered_house' => '2015-03-28']);
    });

    describe('with the State parliaments feature on', function () {
        it('keeps the state terms', function () {
            UserFeatures::setSite(UserFeatures::STATE_PARLIAMENTS, true);

            expect(Person::findVisible(97300)->terms)->toHaveCount(2);
        });
    });

    describe('with the State parliaments feature off', function () {
        it('leaves out the state terms', function () {
            expect(Person::findVisible(97300)->terms->pluck('member_id')->all())->toBe([97301]);
        });
    });

    describe('with a person who has never sat', function () {
        it('is null', function () {
            expect(Person::findVisible(97399))->toBeNull();
        });
    });
});
