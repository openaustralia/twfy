<?php

/**
 * @file
 * Making and updating the member rows for NSW speakers. The people are made up.
 */

require_once __DIR__ . '/../bootstrap.php';

use OpenAustralia\TWFY\Models\Member;
use OpenAustralia\TWFY\NswImport\NswChamber;
use OpenAustralia\TWFY\NswImport\NswMembers;

uses(TransactionalTestCase::class);

const NSW_MEMBERS_ID = 7;

beforeEach(function () {
    $this->ensure = fn (array $names, string $electorate = 'Exampleton', string $date = '2026-03-05'): int => (new NswMembers())->ensure(NSW_MEMBERS_ID, $names, $electorate, NswChamber::LegislativeAssembly, $date);
    $this->member = fn (): Member => Member::findOrFail(NswMembers::memberId(NSW_MEMBERS_ID, NswChamber::LegislativeAssembly));
});

describe('NswMembers::ensure()', function () {
    describe('for a speaker not seen before', function () {
        beforeEach(function () {
            $this->id = ($this->ensure)(['Ms ADA EXAMPLE']);
        });

        it('gives the member id', function () {
            expect($this->id)->toBe(NswMembers::memberId(NSW_MEMBERS_ID, NswChamber::LegislativeAssembly));
        });

        it('saves their name', function () {
            expect(($this->member)()->full_name)->toBe('Ms Ada Example');
        });

        it('saves their electorate', function () {
            expect(($this->member)()->constituency)->toBe('Exampleton');
        });

        it('puts them in the chamber\'s house', function () {
            expect(($this->member)()->house)->toBe(3);
        });
    });

    describe('with a surname alone after the full name', function () {
        it('keeps the first name', function () {
            ($this->ensure)(['Ms ADA EXAMPLE']);
            ($this->ensure)(['Ms EXAMPLE']);

            expect(($this->member)()->first_name)->toBe('Ada');
        });
    });

    describe('with the full name after a surname alone', function () {
        it('fills in the first name', function () {
            ($this->ensure)(['Ms EXAMPLE']);
            ($this->ensure)(['Ms ADA EXAMPLE']);

            expect(($this->member)()->first_name)->toBe('Ada');
        });
    });

    describe('with an office after the person\'s name', function () {
        it('keeps the person\'s name', function () {
            ($this->ensure)(['Ms ADA EXAMPLE']);
            ($this->ensure)(['The SPEAKER']);

            expect(($this->member)()->last_name)->toBe('Example');
        });
    });

    describe('with only an office', function () {
        it('saves the office as the name', function () {
            ($this->ensure)(['The PRESIDENT']);

            expect(($this->member)()->last_name)->toBe('The President');
        });
    });

    describe('with an earlier sitting day later on', function () {
        it('keeps the earliest date they entered', function () {
            ($this->ensure)(['Ms ADA EXAMPLE'], 'Exampleton', '2026-03-05');
            ($this->ensure)(['Ms ADA EXAMPLE'], 'Exampleton', '2026-02-03');

            expect(($this->member)()->entered_house->toDateString())->toBe('2026-02-03');
        });
    });

    describe('with an electorate after one is stored', function () {
        it('keeps the first electorate', function () {
            ($this->ensure)(['Ms ADA EXAMPLE'], 'Exampleton');
            ($this->ensure)(['Ms ADA EXAMPLE'], 'Elsewhere');

            expect(($this->member)()->constituency)->toBe('Exampleton');
        });
    });
});
