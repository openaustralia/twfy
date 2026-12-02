<?php

/**
 * @file
 * Saving NSW members from the members files, and making rows for speakers who are not in them. The people are made up.
 */

require_once __DIR__ . '/../bootstrap.php';

use OpenAustralia\TWFY\Models\Member;
use OpenAustralia\TWFY\NswImport\NswChamber;
use OpenAustralia\TWFY\NswImport\NswMembers;
use OpenAustralia\TWFY\NswImport\NswStint;

uses(TransactionalTestCase::class);

const NSW_MEMBERS_ID = 7;

beforeEach(function () {
    $this->members = new NswMembers();
    $this->stint = fn (array $changes = []): NswStint => new NswStint(...($changes + [
        'nswId' => NSW_MEMBERS_ID,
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
    $this->member = fn (): Member => Member::findOrFail(NswMembers::memberId(NSW_MEMBERS_ID, NswChamber::LegislativeAssembly));
});

describe('NswMembers::save()', function () {
    describe('with a full stint', function () {
        beforeEach(function () {
            $this->saved = $this->members->save(($this->stint)());
        });

        it('gives the member the id from the NSW id', function () {
            expect($this->saved->member_id)->toBe(NswMembers::memberId(NSW_MEMBERS_ID, NswChamber::LegislativeAssembly));
        });

        it('saves the name', function () {
            expect(($this->member)()->full_name)->toBe('Ms Ada Example');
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
            expect(($this->member)()->person_id)->toBe(NswMembers::personId(NSW_MEMBERS_ID));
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

    describe('with a member already stored', function () {
        it('replaces what is stored', function () {
            $this->members->save(($this->stint)());
            $this->members->save(($this->stint)(['party' => 'Other Party']));

            expect(($this->member)()->party)->toBe('Other Party');
        });

        it('keeps one row', function () {
            $this->members->save(($this->stint)());
            $this->members->save(($this->stint)(['party' => 'Other Party']));

            expect(Member::where('person_id', NswMembers::personId(NSW_MEMBERS_ID))->count())->toBe(1);
        });
    });
});

describe('NswMembers::ensure()', function () {
    describe('for a speaker who is not stored', function () {
        beforeEach(function () {
            $this->id = $this->members->ensure(NSW_MEMBERS_ID, ['Ms EXAMPLE', 'Ms ADA EXAMPLE'], 'Exampleton', NswChamber::LegislativeAssembly);
        });

        it('gives the member id', function () {
            expect($this->id)->toBe(NswMembers::memberId(NSW_MEMBERS_ID, NswChamber::LegislativeAssembly));
        });

        it('uses the fullest name', function () {
            expect(($this->member)()->full_name)->toBe('Ms Ada Example');
        });

        it('saves their electorate', function () {
            expect(($this->member)()->constituency)->toBe('Exampleton');
        });
    });

    describe('with only an office', function () {
        it('saves the office as the name', function () {
            $this->members->ensure(NSW_MEMBERS_ID, ['The PRESIDENT'], '', NswChamber::LegislativeAssembly);

            expect(($this->member)()->last_name)->toBe('The President');
        });
    });

    describe('for a member who is stored', function () {
        beforeEach(function () {
            $this->members->save(($this->stint)(['first' => 'Adaline']));
            $this->members->ensure(NSW_MEMBERS_ID, ['Ms ADA EXAMPLE'], 'Elsewhere', NswChamber::LegislativeAssembly);
        });

        it('leaves their name alone', function () {
            expect(($this->member)()->first_name)->toBe('Adaline');
        });

        it('leaves their electorate alone', function () {
            expect(($this->member)()->constituency)->toBe('Exampleton');
        });
    });
});

describe('NswMembers::ensure() for a member of the other chamber', function () {
    beforeEach(function () {
        $this->members->save(($this->stint)());
        $this->id = $this->members->ensure(NSW_MEMBERS_ID, ['Ms ADA EXAMPLE'], '', NswChamber::LegislativeCouncil);
    });

    it('gives the member\'s own row', function () {
        expect($this->id)->toBe(NswMembers::memberId(NSW_MEMBERS_ID, NswChamber::LegislativeAssembly));
    });

    it('makes no second row', function () {
        expect(Member::where('person_id', NswMembers::personId(NSW_MEMBERS_ID))->count())->toBe(1);
    });
});

describe('NswMembers::has()', function () {
    it('is false for a member not stored', function () {
        expect($this->members->has(NSW_MEMBERS_ID))->toBeFalse();
    });

    it('is true for a member stored', function () {
        $this->members->save(($this->stint)());

        expect($this->members->has(NSW_MEMBERS_ID))->toBeTrue();
    });
});
