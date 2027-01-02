<?php

/**
 * @file
 * Saving a state's members from the members files, and making rows for speakers who are not in them, for New South
 * Wales. The people are made up.
 */

require_once __DIR__.'/../bootstrap.php';

use OpenAustralia\TWFY\Enums\State;
use OpenAustralia\TWFY\Models\Member;
use OpenAustralia\TWFY\NswImport\NswChamber;
use OpenAustralia\TWFY\States\StateImportException;
use OpenAustralia\TWFY\States\StateMembers;
use OpenAustralia\TWFY\States\StateStint;

uses(TransactionalTestCase::class);

const NSW_MEMBERS_ID = 7;
const NSW_MEMBERS_NAME = ['title' => 'Ms', 'first' => 'Ada', 'last' => 'Example'];

beforeEach(function () {
    $this->members = new StateMembers(State::NewSouthWales);
    $this->stint = fn (array $changes = []): StateStint => new StateStint(...($changes + [
        'memberId' => StateMembers::memberId(State::NewSouthWales, NSW_MEMBERS_ID, NswChamber::LegislativeAssembly),
        'stateId' => NSW_MEMBERS_ID,
        'chamber' => NswChamber::LegislativeAssembly,
        'title' => 'Ms',
        'first' => 'Ada',
        'last' => 'Example',
        'electorate' => 'Exampleton',
        'party' => 'Example Party',
        'entered' => '2023-03-25',
        'enteredReason' => 'general_election',
        'left' => null,
        'leftReason' => 'still_in_office',
    ]));
    $this->member = fn (): Member => Member::findOrFail(StateMembers::memberId(State::NewSouthWales, NSW_MEMBERS_ID, NswChamber::LegislativeAssembly));
});

it('rejects a speaker whose id exceeds the state range', function () {
    expect(fn () => $this->members->ensure(100001, NSW_MEMBERS_NAME, '', NswChamber::LegislativeAssembly, '2026-03-04'))
        ->toThrow(StateImportException::class, 'Invalid nsw id 100001');
});

describe('StateMembers::save()', function () {
    describe('with a full stint', function () {
        beforeEach(function () {
            $this->saved = $this->members->save(($this->stint)());
        });

        it('gives the id from the state id', function () {
            expect($this->saved->member_id)->toBe(StateMembers::memberId(State::NewSouthWales, NSW_MEMBERS_ID, NswChamber::LegislativeAssembly));
        });

        it('saves the name', function () {
            expect(($this->member)()->full_name)->toBe('Ada Example');
        });

        it('puts them in the chamber\'s house', function () {
            expect(($this->member)()->house)->toBe(3);
        });

        it('saves the party', function () {
            expect(($this->member)()->party)->toBe('Example Party');
        });

        it('saves the date they entered', function () {
            expect(($this->member)()->entered_house->toDateString())->toBe('2023-03-25');
        });

        it('gives them a person id of their own', function () {
            expect(($this->member)()->person_id)->toBe(StateMembers::personId(State::NewSouthWales, NSW_MEMBERS_ID));
        });
    });

    describe('with no dates', function () {
        beforeEach(function () {
            $this->members->save(($this->stint)(['entered' => null]));
        });

        it('saves the unknown start the table uses', function () {
            expect(($this->member)()->entered_house->toDateString())->toBe('1000-01-01');
        });

        it('saves the far future for an end', function () {
            expect(($this->member)()->left_house->toDateString())->toBe('9999-12-31');
        });
    });

    describe('with a date of birth', function () {
        it('saves it', function () {
            $this->members->save(($this->stint)(['dob' => '1960-05-04']));

            expect(($this->member)()->dob->toDateString())->toBe('1960-05-04');
        });

        it('clears it when the files drop it', function () {
            $this->members->save(($this->stint)(['dob' => '1960-05-04']));
            $this->members->save(($this->stint)());

            expect(($this->member)()->dob)->toBeNull();
        });
    });

    describe('with a member already stored', function () {
        it('replaces what is stored', function () {
            $this->members->save(($this->stint)());
            $this->members->save(($this->stint)(['party' => 'Other Party']));

            expect(($this->member)()->party)->toBe('Other Party');
        });

        it('keeps one row', function () {
            $this->members->save(($this->stint)());
            $this->members->save(($this->stint)(['party' => 'Other Party']));

            expect(Member::where('person_id', StateMembers::personId(State::NewSouthWales, NSW_MEMBERS_ID))->count())->toBe(1);
        });
    });
});

describe('StateMembers::ensure()', function () {
    describe('for a speaker who is not stored', function () {
        beforeEach(function () {
            $this->id = $this->members->ensure(NSW_MEMBERS_ID, NSW_MEMBERS_NAME, 'Exampleton', NswChamber::LegislativeAssembly, '2026-03-05');
        });

        it('gives the member id', function () {
            expect($this->id)->toBe(StateMembers::memberId(State::NewSouthWales, NSW_MEMBERS_ID, NswChamber::LegislativeAssembly));
        });

        it('saves the name', function () {
            expect(($this->member)()->full_name)->toBe('Ada Example');
        });

        it('saves their electorate', function () {
            expect(($this->member)()->constituency)->toBe('Exampleton');
        });

        it('says their end is unknown, not that they are still in office', function () {
            expect(($this->member)()->left_reason)->toBe('unknown');
        });
    });

    describe('for a member who is stored', function () {
        beforeEach(function () {
            $this->members->save(($this->stint)(['first' => 'Adaline']));
            $this->members->ensure(NSW_MEMBERS_ID, NSW_MEMBERS_NAME, 'Elsewhere', NswChamber::LegislativeAssembly, '2026-03-05');
        });

        it('leaves their name alone', function () {
            expect(($this->member)()->first_name)->toBe('Adaline');
        });

        it('leaves their electorate alone', function () {
            expect(($this->member)()->constituency)->toBe('Exampleton');
        });
    });
});

describe('StateMembers::ensure() for a member of the other chamber', function () {
    beforeEach(function () {
        $this->members->save(($this->stint)());
        $this->id = $this->members->ensure(NSW_MEMBERS_ID, NSW_MEMBERS_NAME, '', NswChamber::LegislativeCouncil, '2026-03-05');
    });

    it('gives the member\'s own row', function () {
        expect($this->id)->toBe(StateMembers::memberId(State::NewSouthWales, NSW_MEMBERS_ID, NswChamber::LegislativeAssembly));
    });

    it('makes no second row', function () {
        expect(Member::where('person_id', StateMembers::personId(State::NewSouthWales, NSW_MEMBERS_ID))->count())->toBe(1);
    });
});

describe('StateMembers::ensure() for a member with two stints', function () {
    beforeEach(function () {
        $this->members->save(($this->stint)(['memberId' => 3000073, 'party' => 'First Party', 'entered' => '2020-01-01', 'left' => '2022-05-05', 'leftReason' => 'changed_party']));
        $this->members->save(($this->stint)(['memberId' => 3000074, 'party' => 'Second Party', 'entered' => '2022-05-05', 'enteredReason' => 'changed_party']));
        $this->forDay = fn (string $date): int => $this->members->ensure(NSW_MEMBERS_ID, NSW_MEMBERS_NAME, '', NswChamber::LegislativeAssembly, $date);
    });

    it('gives the stint that covers the day', function () {
        expect(($this->forDay)('2021-06-01'))->toBe(3000073);
    });

    it('gives the later stint on the day it changes', function () {
        expect(($this->forDay)('2022-05-05'))->toBe(3000074);
    });

    it('gives the latest stint when none covers the day', function () {
        expect(($this->forDay)('2010-01-01'))->toBe(3000074);
    });

    it('makes no extra row', function () {
        ($this->forDay)('2010-01-01');

        expect(Member::where('person_id', StateMembers::personId(State::NewSouthWales, NSW_MEMBERS_ID))->count())->toBe(2);
    });
});

describe('StateMembers::covers()', function () {
    it('is false for a member not stored', function () {
        expect($this->members->covers(NSW_MEMBERS_ID, '2026-03-05'))->toBeFalse();
    });

    it('is true for a stint with no dates', function () {
        $this->members->save(($this->stint)(['entered' => null]));

        expect($this->members->covers(NSW_MEMBERS_ID, '2026-03-05'))->toBeTrue();
    });

    it('is false for a row made from the Hansard', function () {
        $this->members->ensure(NSW_MEMBERS_ID, NSW_MEMBERS_NAME, 'Exampleton', NswChamber::LegislativeAssembly, '2026-03-05');

        expect($this->members->covers(NSW_MEMBERS_ID, '2026-03-05'))->toBeFalse();
    });

    it('is false before the stint began', function () {
        $this->members->save(($this->stint)(['entered' => '2023-03-25']));

        expect($this->members->covers(NSW_MEMBERS_ID, '2023-03-24'))->toBeFalse();
    });

    it('is false after the stint ended', function () {
        $this->members->save(($this->stint)(['left' => '2024-01-01', 'leftReason' => 'resigned']));

        expect($this->members->covers(NSW_MEMBERS_ID, '2024-01-02'))->toBeFalse();
    });
});

describe('for a member linked to someone in another parliament', function () {
    beforeEach(function () {
        $this->members = new StateMembers(State::NewSouthWales, [NSW_MEMBERS_ID => 10555]);
        $this->members->save(($this->stint)());
    });

    it('saves them under the person they are linked to', function () {
        expect(($this->member)()->person_id)->toBe(10555);
    });

    it('still finds their rows to say who covers a day', function () {
        expect($this->members->covers(NSW_MEMBERS_ID, '2026-03-05'))->toBeTrue();
    });

    it('gives a speaker the row they already have', function () {
        expect($this->members->ensure(NSW_MEMBERS_ID, NSW_MEMBERS_NAME, 'Exampleton', NswChamber::LegislativeAssembly, '2026-03-05'))->toBe(StateMembers::memberId(State::NewSouthWales, NSW_MEMBERS_ID, NswChamber::LegislativeAssembly));
    });

    it('makes no second row for a speaker', function () {
        $this->members->ensure(NSW_MEMBERS_ID, NSW_MEMBERS_NAME, 'Exampleton', NswChamber::LegislativeAssembly, '2026-03-05');

        expect(Member::where('first_name', 'Ada')->count())->toBe(1);
    });

    it('moves them when the link is added after they were saved', function () {
        (new StateMembers(State::NewSouthWales))->save(($this->stint)());
        $this->members->save(($this->stint)());

        expect(($this->member)()->person_id)->toBe(10555);
    });

    it('reads the state id from the row', function () {
        expect(StateMembers::stateIdOfMember(State::NewSouthWales, ($this->member)()->member_id))->toBe(NSW_MEMBERS_ID);
    });
});

describe('StateMembers::markUnlisted()', function () {
    beforeEach(function () {
        // A speaker the files do not list, made as still in office, as the loader once did.
        $this->members->save(($this->stint)());
        $this->listed = StateMembers::memberId(State::NewSouthWales, NSW_MEMBERS_ID + 1, NswChamber::LegislativeAssembly);
        $this->members->save(($this->stint)(['memberId' => $this->listed, 'stateId' => NSW_MEMBERS_ID + 1, 'first' => 'Bea', 'last' => 'Listed']));
        $this->changed = $this->members->markUnlisted([$this->listed]);
    });

    it('changes the rows not in the files', function () {
        expect($this->changed)->toBe(1);
    });

    it('says their end is unknown', function () {
        expect(($this->member)()->left_reason)->toBe('unknown');
    });

    it('leaves the rows in the files alone', function () {
        expect(Member::find($this->listed)->left_reason)->toBe('still_in_office');
    });

    it('leaves federal rows alone', function () {
        Member::create(['member_id' => 97801, 'person_id' => 97801, 'house' => 1, 'first_name' => 'Fed', 'last_name' => 'Eral', 'constituency' => 'Fedville', 'entered_house' => '2020-01-01', 'left_house' => '9999-12-31', 'left_reason' => 'still_in_office']);
        $this->members->markUnlisted([]);

        expect(Member::find(97801)->left_reason)->toBe('still_in_office');
    });
});
