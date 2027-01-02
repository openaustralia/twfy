<?php

/**
 * @file
 * The Victorian pages under /states/vic, through Laravel's routes. Uses fictional people and made-up debates.
 */

require_once __DIR__.'/../../../bootstrap.php';
require_once __DIR__.'/../../../../www/includes/utility.php';
require_once __DIR__.'/../../Support/MemberPageStubs.php';

use OpenAustralia\TWFY\Features\UserFeatures;
use OpenAustralia\TWFY\Models\Epobject;
use OpenAustralia\TWFY\Models\Hansard;
use OpenAustralia\TWFY\Models\Member;
use OpenAustralia\TWFY\Models\User;

uses(TransactionalTestCase::class);

const VIC_SPEC_DAY = '2026-09-24';

/**
 * Saves one item of a Victorian Legislative Assembly day, and returns it.
 *
 * @param  array<string, mixed>  $row
 *                                     Anything to set on the hansard row.
 */
function vic_spec_item(string $body, int $position, array $row = []): Hansard
{
    $text = Epobject::create(['title' => '', 'body' => $body, 'type' => 1]);

    return Hansard::create($row + [
        'epobject_id' => $text->epobject_id,
        'gid' => 'uk.org.publicwhip/vicla/'.VIC_SPEC_DAY.'.1.'.$position,
        'htype' => 10,
        'speaker_id' => 0,
        'major' => 301,
        'minor' => 0,
        'section_id' => 0,
        'subsection_id' => 0,
        'hpos' => $position,
        'hdate' => VIC_SPEC_DAY,
        'htime' => null,
        'source_url' => '',
        'proof' => false,
    ]);
}

beforeEach(function () {
    MemberPageStubs::bind();

    Member::create([
        'member_id' => 4050001,
        'house' => 5,
        'title' => 'Ms',
        'first_name' => 'Pat',
        'last_name' => 'Placeholder',
        'constituency' => 'Exampleton',
        'party' => 'Sample Party',
        'entered_house' => '2022-11-26',
        'left_house' => '9999-12-31',
        'left_reason' => 'still_in_office',
        'person_id' => 4005000,
    ]);
    $questions = vic_spec_item('Questions without notice', 1);
    $topic = vic_spec_item('Example roads', 2, ['htype' => 11, 'section_id' => $questions->epobject_id]);
    vic_spec_item('<p>My question is to the minister.</p>', 3, [
        'htype' => 12,
        'speaker_id' => 4050001,
        'section_id' => $questions->epobject_id,
        'subsection_id' => $topic->epobject_id,
        'htime' => '14:03:00',
    ]);

    $person = User::create([
        'firstname' => 'Ada',
        'lastname' => 'Vicspec',
        'email' => 'user.vicspec@example.test',
        'status' => 'User',
        'password' => 'a-hash',
    ]);
    UserFeatures::setOverride($person, UserFeatures::STATE_PARLIAMENTS, true);
    $this->person = $person;
});

afterEach(function () {
    MemberPageStubs::restoreVisitor();
    laravel_spec_new_request();
});

describe('GET /states/vic/...', function () {
    it('answers 404 when signed out', function () {
        expect(MemberPageStubs::get('/states/vic/assembly')->getStatusCode())->toBe(404);
    });

    describe('for someone it was turned on for', function () {
        beforeEach(function () {
            MemberPageStubs::visitor('', $this->person->user_id);
            $this->page = fn (string $address): string => MemberPageStubs::get($address)->getContent();
        });

        it('sends the Assembly to its year of sitting days', function () {
            expect(MemberPageStubs::get('/states/vic/assembly')->headers->get('Location'))->toBe('http://localhost/hansard?state=vic&house=assembly');
        });

        it('links the Assembly\'s day', function () {
            expect(($this->page)('/hansard/?state=vic&house=assembly&year=2026'))->toContain('href="/debates/?state=vic&amp;house=assembly&amp;d=2026-09-24"');
        });

        it('lists a day\'s topics', function () {
            expect(($this->page)('/states/vic/assembly/'.VIC_SPEC_DAY))->toContain('Questions without notice', 'href="/states/vic/assembly/2026-09-24/1"', 'Example roads');
        });

        it('shows a topic\'s speeches', function () {
            expect(($this->page)('/states/vic/assembly/'.VIC_SPEC_DAY.'/1'))->toContain('My question is to the minister.', 'Pat Placeholder', '(Exampleton)');
        });

        it('links the speaker to their profile', function () {
            expect(($this->page)('/states/vic/assembly/'.VIC_SPEC_DAY.'/1'))->toContain('href="/states/vic/members/5000"');
        });

        it('lists the Assembly\'s members', function () {
            expect(($this->page)('/states/vic/assembly/members'))->toContain('All Victoria members', 'Pat Placeholder', 'Sample Party');
        });

        it('leads back from a topic', function () {
            expect(($this->page)('/states/vic/assembly/'.VIC_SPEC_DAY.'/1'))->toContain('<a href="/states#vic"', '<a href="/hansard?state=vic&amp;house=assembly"', '<a href="/states/vic/assembly/2026-09-24"');
        });

        it('heads the members with the flag', function () {
            expect(($this->page)('/states/vic/assembly/members'))->toContain('src="/images/flags/au-vic.svg"');
        });

        it('heads the members with the house', function () {
            expect(($this->page)('/states/vic/assembly/members'))->toContain('Lower house');
        });

        it('shows a member\'s profile', function () {
            expect(($this->page)('/states/vic/members/5000'))->toContain('Pat Placeholder', 'Victorian Legislative Assembly', 'My question is to the minister.');
        });

        it('shows the state\'s flag', function () {
            expect(($this->page)('/states/vic/members/5000'))->toContain('src="/images/flags/au-vic.svg" alt="Flag of Victoria"');
        });

        it('says it is the lower house', function () {
            expect(($this->page)('/states/vic/members/5000'))->toContain('Lower house');
        });

        describe('with a Council member', function () {
            beforeEach(function () {
                Member::create([
                    'member_id' => 4060002,
                    'house' => 6,
                    'title' => 'Mr',
                    'first_name' => 'Sam',
                    'last_name' => 'Sampleton',
                    'constituency' => 'Example Region',
                    'party' => 'Sample Party',
                    'entered_house' => '2022-11-26',
                    'left_house' => '9999-12-31',
                    'left_reason' => 'still_in_office',
                    'person_id' => 4006000,
                ]);
            });

            it('says it is the upper house', function () {
                expect(($this->page)('/states/vic/members/6000'))->toContain('Upper house');
            });

            describe('who sat in the Assembly first', function () {
                beforeEach(function () {
                    Member::create([
                        'member_id' => 4060001,
                        'house' => 5,
                        'title' => 'Mr',
                        'first_name' => 'Sam',
                        'last_name' => 'Sampleton',
                        'constituency' => 'Testville',
                        'party' => 'Sample Party',
                        'entered_house' => '2018-11-24',
                        'left_house' => '2022-11-25',
                        'left_reason' => 'retired',
                        'person_id' => 4006000,
                    ]);
                });

                it('shows only the latest house', function () {
                    expect(($this->page)('/states/vic/members/6000'))->not->toContain('Lower house');
                });
            });
        });

        it('links to the Parliament\'s page', function () {
            expect(($this->page)('/states/vic/members/5000'))->toContain('href="https://www.parliament.vic.gov.au/members/5000"', 'Parliament of Victoria web page for Pat Placeholder');
        });

        it('gives a member\'s feed', function () {
            expect(($this->page)('/states/vic/members/5000/feed'))->toContain('<link>http://localhost/states/vic/assembly/2026-09-24/1#2026-09-24.1.3</link>');
        });

        it('answers 404 for a NSW member number', function () {
            expect(MemberPageStubs::get('/states/nsw/members/5000')->getStatusCode())->toBe(404);
        });

        it('answers 404 for an unknown chamber', function () {
            expect(MemberPageStubs::get('/states/vic/house')->getStatusCode())->toBe(404);
        });

        it('answers 404 for a state not loaded', function () {
            expect(MemberPageStubs::get('/states/qld/assembly')->getStatusCode())->toBe(404);
        });
    });
});
