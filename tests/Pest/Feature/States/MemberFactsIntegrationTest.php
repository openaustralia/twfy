<?php

/**
 * @file
 * What the State and territory parliaments page says about each sitting member. Uses fictional people.
 */

require_once __DIR__.'/../../../bootstrap.php';

use OpenAustralia\TWFY\Models\Epobject;
use OpenAustralia\TWFY\Models\Hansard;
use OpenAustralia\TWFY\Models\Member;
use OpenAustralia\TWFY\NswImport\NswChamber;
use OpenAustralia\TWFY\Parliament\StateChamber;
use OpenAustralia\TWFY\States\MemberFacts;
use OpenAustralia\TWFY\VicImport\VicChamber;

uses(TransactionalTestCase::class);

/**
 * Saves a term in a state house.
 *
 * @param  array<string, mixed>  $row
 *                                     What to set on the member row.
 */
function member_facts_spec_term(int $id, string $entered, array $row = []): void
{
    Member::create($row + [
        'member_id' => $id,
        'house' => 3,
        'first_name' => 'Sam',
        'last_name' => 'Sample',
        'constituency' => 'Testville',
        'party' => 'Party A',
        'entered_house' => $entered,
        'left_house' => '9999-12-31',
        'left_reason' => 'still_in_office',
        'person_id' => 3999001,
    ]);
}

describe('MemberFacts', function () {
    beforeEach(function () {
        $this->facts = fn (StateChamber $chamber, bool $hasDebates = true): array => MemberFacts::load([$chamber], Member::sittingByHouse([$chamber]))->in($chamber, $hasDebates)[3999001];
    });

    it('gives the party and electorate', function () {
        member_facts_spec_term(3990011, '2023-03-25');

        expect(($this->facts)(NswChamber::cases()[0]))->toMatchArray(['Party' => 'Party A', 'Electorate' => 'Testville']);
    });

    it('leaves out a party not recorded', function () {
        member_facts_spec_term(3990011, '2023-03-25', ['party' => '']);

        expect(($this->facts)(NswChamber::cases()[0]))->not->toHaveKey('Party');
    });

    it('keeps terms in another house apart', function () {
        member_facts_spec_term(3990011, '2019-03-23', ['house' => 4, 'left_house' => '2023-03-24', 'left_reason' => 'resigned']);
        member_facts_spec_term(3990012, '2023-03-25');
        $chambers = NswChamber::cases();

        expect(MemberFacts::load($chambers, Member::sittingByHouse($chambers))->in($chambers[0], true)[3999001]['Member since'])->toBe('25 March 2023');
    });

    it('says when the whole state elects them', function () {
        member_facts_spec_term(3990011, '2023-03-25', ['house' => 4, 'constituency' => '']);

        expect(($this->facts)(NswChamber::cases()[1])['Electorate'])->toBe('The whole state');
    });

    it('calls a Victorian Council seat a region', function () {
        member_facts_spec_term(3990011, '2023-03-25', ['house' => 6]);

        expect(($this->facts)(VicChamber::cases()[1])['Region'])->toBe('Testville');
    });

    describe('Member since', function () {
        it('joins terms that run on', function () {
            member_facts_spec_term(3990011, '2019-03-23', ['left_house' => '2023-03-24', 'left_reason' => 'general_election']);
            member_facts_spec_term(3990012, '2023-03-25');

            expect(($this->facts)(NswChamber::cases()[0])['Member since'])->toBe('23 March 2019');
        });

        it('starts again after a break', function () {
            member_facts_spec_term(3990011, '2011-03-26', ['left_house' => '2019-03-22', 'left_reason' => 'general_election']);
            member_facts_spec_term(3990012, '2023-03-25');

            expect(($this->facts)(NswChamber::cases()[0])['Member since'])->toBe('25 March 2023');
        });

        it('is unconfirmed when not known', function () {
            member_facts_spec_term(3990011, '1000-01-01');

            expect(($this->facts)(NswChamber::cases()[0])['Member since'])->toBe('Unconfirmed');
        });
    });

    describe('Last spoke', function () {
        beforeEach(function () {
            member_facts_spec_term(3990011, '2023-03-25');
        });

        it('gives the latest day', function () {
            foreach (['2036-03-04', '2036-03-05'] as $day) {
                Hansard::create([
                    'epobject_id' => Epobject::create(['title' => '', 'body' => '<p>Made up.</p>', 'type' => 1])->epobject_id,
                    'gid' => "uk.org.publicwhip/nswla/$day.1.1",
                    'htype' => 12,
                    'speaker_id' => 3990011,
                    'major' => 201,
                    'minor' => 0,
                    'section_id' => 0,
                    'subsection_id' => 0,
                    'hpos' => 1,
                    'hdate' => $day,
                    'source_url' => '',
                    'proof' => false,
                ]);
            }

            expect(($this->facts)(NswChamber::cases()[0])['Last spoke'])->toBe('5 March 2036');
        });

        it('says when we have no speech', function () {
            expect(($this->facts)(NswChamber::cases()[0])['Last spoke'])->toBe('Not in the debates we have');
        });

        it('is left out with no debates loaded', function () {
            expect(($this->facts)(NswChamber::cases()[0], false))->not->toHaveKey('Last spoke');
        });
    });
});
