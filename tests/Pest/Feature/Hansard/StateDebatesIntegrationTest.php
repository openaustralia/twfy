<?php

/**
 * @file
 * A state parliament's sitting day, proceeding, topic or speech at /debates/?state=, through Laravel's routes. Uses
 * fictional people and made-up debates.
 */

require_once __DIR__.'/../../../bootstrap.php';
require_once __DIR__.'/../../../../www/includes/data.php';
require_once __DIR__.'/../../../../www/includes/utility.php';
require_once __DIR__.'/../../Support/MemberPageStubs.php';

use OpenAustralia\TWFY\Features\UserFeatures;
use OpenAustralia\TWFY\Models\Epobject;
use OpenAustralia\TWFY\Models\Hansard;
use OpenAustralia\TWFY\Models\Member;
use OpenAustralia\TWFY\Models\User;

uses(TransactionalTestCase::class);

/**
 * Saves an item of a made-up sitting day, and returns it.
 *
 * @param  array<string, mixed>  $row
 *                                     Anything to set on the hansard row.
 */
function state_debates_spec_item(string $id, int $htype, string $body, int $hpos, ?Hansard $section = null, ?Hansard $topic = null, array $row = []): Hansard
{
    $text = Epobject::create(['title' => '', 'body' => $body, 'type' => 1]);

    return Hansard::create($row + [
        'epobject_id' => $text->epobject_id,
        'gid' => 'uk.org.publicwhip/nswla/2036-03-05.'.$id,
        'htype' => $htype,
        'speaker_id' => 0,
        'major' => 201,
        'minor' => 0,
        'section_id' => $section?->epobject_id ?? 0,
        'subsection_id' => $topic?->epobject_id ?? 0,
        'hpos' => $hpos,
        'hdate' => '2036-03-05',
        'htime' => null,
        'source_url' => '',
        'proof' => false,
    ]);
}

beforeEach(function () {
    MemberPageStubs::bind();
    $GLOBALS['DATA'] = new DATA;
    Member::create([
        'member_id' => 3040001,
        'house' => 3,
        'title' => 'Mr',
        'first_name' => 'Sam',
        'last_name' => 'Sample',
        'constituency' => 'Testville',
        'party' => 'Sample Party',
        'entered_house' => '2023-03-25',
        'left_house' => '9999-12-31',
        'left_reason' => 'still_in_office',
        'person_id' => 3004000,
    ]);
    $bills = state_debates_spec_item('1.1', 10, 'Made-up Bills', 1);
    state_debates_spec_item('1.2', 11, 'Example Bill 2036', 2, $bills);
    $second = state_debates_spec_item('1.3', 11, 'Second Reading Debate', 3, $bills);
    state_debates_spec_item('1.4', 12, '<p>I support the made-up bill.</p>', 4, $bills, $second, ['speaker_id' => 3040001]);
    state_debates_spec_item('1.5', 12, '<p>The CLERK: A made-up notice.</p>', 5, $bills, $second);
    $third = state_debates_spec_item('1.6', 11, 'Third Reading', 6, $bills);
    state_debates_spec_item('1.7', 12, '<p>The made-up bill is read a third time.</p>', 7, $bills, $third);
    $statements = state_debates_spec_item('2.1', 10, 'Made-up Statements', 8);
    state_debates_spec_item('2.2', 11, 'Made-up Silence', 9, $statements);

    $this->person = User::create([
        'firstname' => 'Ada',
        'lastname' => 'Statedebates',
        'email' => 'user.statedebates@example.test',
        'status' => 'User',
        'password' => 'a-hash',
    ]);
    UserFeatures::setOverride($this->person, UserFeatures::STATE_PARLIAMENTS, true);
    $this->get = fn (string $query) => MemberPageStubs::get('/debates/?'.$query);
    $this->page = fn (string $query): string => ($this->get)('state=nsw&house=assembly&'.$query)->getContent();
});

afterEach(function () {
    unset($GLOBALS['DATA']);
    MemberPageStubs::restoreVisitor();
    laravel_spec_new_request();
});

describe('GET /debates/?state=', function () {
    it('answers 404 when signed out', function () {
        expect(($this->get)('state=nsw&house=assembly&d=2036-03-05')->getStatusCode())->toBe(404);
    });

    describe('for someone it was turned on for', function () {
        beforeEach(function () {
            MemberPageStubs::visitor('', $this->person->user_id);
        });

        it('answers 404 for a bad address', function (string $query) {
            expect(($this->get)($query)->getStatusCode())->toBe(404);
        })->with([
            'an unknown state' => 'state=zz&house=assembly&d=2036-03-05',
            'an unknown house' => 'state=nsw&house=senate&d=2036-03-05',
            'no house, of two' => 'state=nsw&d=2036-03-05',
            'the other house' => 'state=nsw&house=council&d=2036-03-05',
            'another state' => 'state=vic&house=assembly&d=2036-03-05',
            'an unknown item' => 'state=nsw&house=assembly&id=2036-03-05.9.9',
        ]);

        it('sends a house alone to its year', function () {
            expect(($this->get)('state=nsw&house=assembly')->headers->get('Location'))->toBe('http://localhost/hansard?state=nsw&house=assembly');
        });

        it('shows a year', function () {
            expect(($this->page)('y=2036'))->toContain('NSW Parliament debates in 2036, in the Legislative Assembly');
        });

        describe('when it is a day', function () {
            it('names the house', function () {
                expect(($this->page)('d=2036-03-05'))->toContain('New South Wales Legislative Assembly</p>');
            });

            it('shows the state\'s flag', function () {
                expect(($this->page)('d=2036-03-05'))->toContain('alt="Flag of New South Wales"');
            });

            it('links to the state\'s debates', function () {
                expect(($this->page)('d=2036-03-05'))->toContain('<a href="/hansard?state=nsw"');
            });

            it('joins an empty heading to the next', function () {
                expect(($this->page)('d=2036-03-05'))->toContain('>Example Bill 2036; Second Reading Debate</a>');
            });

            it('joins it to those after as well', function () {
                expect(($this->page)('d=2036-03-05'))->toContain('>Example Bill 2036; Third Reading</a>');
            });

            it('leaves out the empty heading', function () {
                expect(($this->page)('d=2036-03-05'))->not->toContain('>Example Bill 2036</a>');
            });

            it('has no draft notice when final', function () {
                expect(($this->page)('d=2036-03-05'))->not->toContain('proof (draft) Hansard');
            });

            it('says when it is a draft', function () {
                Hansard::where('hdate', '2036-03-05')->update(['proof' => true]);

                expect(($this->page)('d=2036-03-05'))->toContain('proof (draft) Hansard');
            });

            it('keeps one with nothing after it', function () {
                expect(($this->page)('d=2036-03-05'))->toContain('>Made-up Silence</a>');
            });
        });

        describe('when it is a proceeding', function () {
            it('joins an empty heading to the next', function () {
                expect(($this->page)('id=2036-03-05.1.1'))->toContain('>Example Bill 2036; Second Reading Debate</a>');
            });

            it('counts only the topics it lists', function () {
                expect(($this->page)('id=2036-03-05.1.1'))->toContain('2 topics · 3 speeches');
            });
        });

        describe('when it is a topic', function () {
            it('shows its speeches', function () {
                expect(($this->page)('id=2036-03-05.1.3'))->toContain('I support the made-up bill.');
            });

            it('leaves out the next topic\'s', function () {
                expect(($this->page)('id=2036-03-05.1.3'))->not->toContain('The made-up bill is read a third time.');
            });

            it('names the next topic in full', function () {
                expect(($this->page)('id=2036-03-05.1.3'))->toContain('Example Bill 2036; Third Reading</span>');
            });

            it('steps over empty headings', function () {
                expect(($this->page)('id=2036-03-05.1.3'))->not->toContain('rel="prev"');
            });

            it('links to the speaker\'s profile', function () {
                expect(($this->page)('id=2036-03-05.1.3'))->toContain('<a href="/states/nsw/members/4000"');
            });

            it('gives their electorate and party', function () {
                expect(($this->page)('id=2036-03-05.1.3'))->toContain('(Testville, Sample Party)');
            });

            it('shows their initials with no photo', function () {
                expect(($this->page)('id=2036-03-05.1.3'))->toContain('>SS</a>');
            });

            it('says when a speaker is unknown', function () {
                expect(($this->page)('id=2036-03-05.1.3'))->toContain('Unknown speaker');
            });

            it('says when nothing was said', function () {
                expect(($this->page)('id=2036-03-05.2.2'))->toContain('Nothing was said under this heading.');
            });
        });

        it('sends an empty heading to the next', function () {
            expect(($this->get)('state=nsw&house=assembly&id=2036-03-05.1.2')->headers->get('Location'))->toBe('http://localhost/debates/?state=nsw&house=assembly&id=2036-03-05.1.3');
        });

        it('keeps the search words when it does', function () {
            expect(($this->get)('state=nsw&house=assembly&id=2036-03-05.1.2&s=made-up+bill')->headers->get('Location'))->toBe('http://localhost/debates/?state=nsw&house=assembly&id=2036-03-05.1.3&s=made-up+bill');
        });

        it('shows one speech on its own', function () {
            expect(($this->page)('id=2036-03-05.1.4'))->toContain('This is one speech from a longer debate.');
        });
    });
});
