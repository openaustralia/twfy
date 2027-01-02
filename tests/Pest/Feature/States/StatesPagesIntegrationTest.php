<?php

/**
 * @file
 * The State parliaments pages at /states, through Laravel's routes. Uses fictional people and made-up debates.
 */

require_once __DIR__.'/../../../bootstrap.php';
require_once __DIR__.'/../../../../www/includes/utility.php';
require_once __DIR__.'/../../Support/MemberPageStubs.php';

use Illuminate\Support\Carbon;
use OpenAustralia\TWFY\Features\UserFeatures;
use OpenAustralia\TWFY\Models\Epobject;
use OpenAustralia\TWFY\Models\Hansard;
use OpenAustralia\TWFY\Models\Member;
use OpenAustralia\TWFY\Models\User;
use Symfony\Component\HttpFoundation\Response;

uses(TransactionalTestCase::class);

const STATES_SPEC_DAY = '2026-03-05';

/**
 * Saves one item of a day's debates, and returns it.
 *
 * @param  array<string, mixed>  $row
 *                                     Anything to set on the hansard row.
 */
function states_spec_item(string $body, int $position, array $row = []): Hansard
{
    $text = Epobject::create(['title' => '', 'body' => $body, 'type' => 1]);

    return Hansard::create($row + [
        'epobject_id' => $text->epobject_id,
        'gid' => 'uk.org.publicwhip/nswla/'.STATES_SPEC_DAY.'.1.'.$position,
        'htype' => 10,
        'speaker_id' => 0,
        'major' => 201,
        'minor' => 0,
        'section_id' => 0,
        'subsection_id' => 0,
        'hpos' => $position,
        'hdate' => STATES_SPEC_DAY,
        'htime' => null,
        'source_url' => '',
        'proof' => false,
    ]);
}

/**
 * A person with a role.
 */
function states_spec_person(string $role): User
{
    return User::create([
        'firstname' => 'Ada',
        'lastname' => 'Statesspec',
        'email' => strtolower($role).'.statesspec@example.test',
        'status' => $role,
        'password' => 'a-hash',
    ]);
}

/**
 * An ordinary user a Superuser has turned State parliaments on for.
 */
function states_spec_enabled_person(): User
{
    $person = states_spec_person('User');
    UserFeatures::setOverride($person, UserFeatures::STATE_PARLIAMENTS, true);

    return $person;
}

beforeEach(function () {
    MemberPageStubs::bind();

    Member::create([
        'member_id' => 3040001,
        'house' => 3,
        'title' => 'Mr',
        'first_name' => 'Sam',
        'last_name' => 'Sample',
        'constituency' => 'Testville',
        'entered_house' => '2023-03-25',
        'left_house' => '9999-12-31',
        'left_reason' => 'still_in_office',
        'person_id' => 3004000,
    ]);
    $bills = states_spec_item('Bills', 1);
    $bill = states_spec_item('Example Bill 2026', 2, ['htype' => 11, 'section_id' => $bills->epobject_id]);
    states_spec_item('<p>I thank the House.</p>', 3, [
        'htype' => 12,
        'speaker_id' => 3040001,
        'section_id' => $bills->epobject_id,
        'subsection_id' => $bill->epobject_id,
        'htime' => '10:24:27',
    ]);
    states_spec_item('<p>Motion agreed to.</p>', 4, ['htype' => 13, 'section_id' => $bills->epobject_id, 'subsection_id' => $bill->epobject_id]);
});

afterEach(function () {
    MemberPageStubs::restoreVisitor();
    laravel_spec_new_request();
});

describe('GET /states', function () {
    describe('for a visitor who is signed out on the list', function () {
        it('answers 404', function () {
            expect(MemberPageStubs::get('/states')->getStatusCode())->toBe(404);
        });
    });

    describe('for an ordinary user', function () {
        it('answers 404', function () {
            MemberPageStubs::visitor('', states_spec_person('User')->user_id);

            expect(MemberPageStubs::get('/states')->getStatusCode())->toBe(404);
        });
    });

    describe('for a user it was turned on for', function () {
        it('answers 200', function () {
            MemberPageStubs::visitor('', states_spec_enabled_person()->user_id);

            expect(MemberPageStubs::get('/states')->getStatusCode())->toBe(200);
        });
    });

    describe('for an Administrator it was not turned on for', function () {
        it('answers 404', function () {
            MemberPageStubs::visitor('', states_spec_person('Administrator')->user_id);

            expect(MemberPageStubs::get('/states')->getStatusCode())->toBe(404);
        });
    });

    describe('for someone it was turned on for, on the list', function () {
        beforeEach(function () {
            MemberPageStubs::visitor('', states_spec_enabled_person()->user_id);
            $this->page = fn (): string => MemberPageStubs::get('/states')->getContent();
        });

        it('answers 200', function () {
            expect(MemberPageStubs::get('/states')->getStatusCode())->toBe(200);
        });

        it('draws the page in the site layout', function () {
            expect(($this->page)())->toContain('[top:states:]', '[bottom]');
        });

        it('lists every state and territory', function () {
            expect(($this->page)())->toContain(
                'New South Wales', 'Victoria', 'Queensland', 'Western Australia', 'South Australia', 'Tasmania',
                'Australian Capital Territory', 'Northern Territory',
            );
        });

        it('names both houses of the state', function () {
            expect(($this->page)())->toContain('House of Assembly');
        });

        it('links each house\'s debates, members', function () {
            expect(($this->page)())->toContain(
                'href="http://localhost/states/nsw/assembly"',
                'href="http://localhost/states/nsw/assembly/members"',
                'href="http://localhost/states/nsw/council"',
                'href="http://localhost/states/nsw/council/members"',
            );
        });

        it('links Victoria\'s houses too', function () {
            expect(($this->page)())->toContain(
                'href="http://localhost/states/vic/assembly"',
                'href="http://localhost/states/vic/council/members"',
            );
        });

        it('links South Australia\'s houses', function () {
            expect(($this->page)())->toContain(
                'href="http://localhost/states/sa/assembly"',
                'href="http://localhost/states/sa/council/members"',
            );
        });

        it('links the ACT\'s house', function () {
            expect(($this->page)())->toContain('href="http://localhost/states/act/assembly/members"');
        });

        it('links the Northern Territory\'s house', function () {
            expect(($this->page)())->toContain('href="http://localhost/states/nt/assembly/members"');
        });

        it('colours each card in its state\'s colours', function () {
            $page = ($this->page)();

            expect($page)->toContain('h-2 bg-sky-800', 'h-2 bg-[#6b1230]', 'h-2 bg-neutral-900');
        });

        it('greys out the states not added yet', function () {
            expect(($this->page)())->toContain('Not added yet', 'aria-disabled="true">Debates<', 'aria-disabled="true">Members<');
        });

        it('links both Western Australian member lists without offering debates', function () {
            expect(($this->page)())->toContain('Members available', '/states/wa/assembly/members', '/states/wa/council/members');
        });

        it('links each WA archive when that house has a sitting day', function () {
            states_spec_item('Historical sitting', 1, [
                'major' => 702,
                'hdate' => '1874-08-06',
                'gid' => 'uk.org.publicwhip/walc/1874-08-06.1.1',
            ]);
            expect(($this->page)())->toContain('href="http://localhost/states/wa/council"')
                ->not->toContain('href="http://localhost/states/wa/assembly"');
            expect(MemberPageStubs::get('/states/wa/council/1874-08-06')->getStatusCode())->toBe(200);
        });

        it('disables debates where unavailable', function () {
            expect(substr_count(($this->page)(), 'aria-disabled="true">Debates<'))->toBe(5);
        });

        it('marks Tasmania as blocked', function () {
            expect(($this->page)())->toContain('popovertarget="blocked-tas"');
        });

        it('links both Tasmanian member lists without offering debates', function () {
            expect(($this->page)())->toContain('Members available', '/states/tas/assembly/members', '/states/tas/council/members')
                ->not->toContain('/states/tas/assembly"');
        });

        it('says why Tasmania is blocked', function () {
            expect(($this->page)())->toContain('Debates blocked by robots.txt and by publishing only in PDF.');
        });

        it('marks the Northern Territory manual only', function () {
            expect(($this->page)())->toContain('popovertarget="manual-nt"');
        });

        it('says why it is manual only', function () {
            expect(($this->page)())->toContain('match each speaker by name');
        });
    });
});

describe('GET /states/nsw/members/{nswId}', function () {
    it('answers 404 when signed out', function () {
        expect(MemberPageStubs::get('/states/nsw/members/4000')->getStatusCode())->toBe(404);
    });

    describe('for someone it was turned on for, reading a profile', function () {
        beforeEach(function () {
            MemberPageStubs::visitor('', states_spec_enabled_person()->user_id);
            $this->page = fn (string $address = '/states/nsw/members/4000'): string => MemberPageStubs::get($address)->getContent();
        });

        it('answers 200', function () {
            expect(MemberPageStubs::get('/states/nsw/members/4000')->getStatusCode())->toBe(200);
        });

        it('links to the NSW Parliament page', function () {
            expect(($this->page)())->toContain('href="https://www.parliament.nsw.gov.au/members/Pages/member-details.aspx?pk=4000"', 'NSW Parliament web page for Sam Sample');
        });

        it('names the member, house and state', function () {
            expect(($this->page)())->toContain('Sam Sample', 'New South Wales Legislative Assembly');
        });

        it('shows their electorate', function () {
            expect(($this->page)())->toContain('Testville');
        });

        it('is as wide as the federal profile', function () {
            expect(($this->page)())->toContain('mx-auto box-border w-full max-w-[1280px]');
        });

        it('asks for donations in a box', function () {
            expect(($this->page)())->toContain('Did you know this site is run by a charity?', 'lg:w-80');
        });

        it('asks journalists to cite the site', function () {
            expect(($this->page)())->toContain('Journalist?', 'cite OpenAustralia.org');
        });

        it('says an unknown start is unconfirmed', function () {
            Member::where('member_id', 3040001)->update(['entered_house' => '1000-01-01']);
            $page = ($this->page)();

            expect($page)->toContain('Unconfirmed')->not->toContain('1 January 1000');
        });

        it('gives the start date when it is known', function () {
            expect(($this->page)())->toContain('25 March 2023')->not->toContain('Unconfirmed');
        });

        it('links to the member\'s RSS feed', function () {
            expect(($this->page)())->toContain('href="/states/nsw/members/4000/feed"', 'RSS feed');
        });

        it('leaves out the chart for one year', function () {
            // The chart runs to this year, so the day is fixed in the year of the only speech.
            $page = Carbon::withTestNow('2026-07-01', $this->page);

            expect($page)->not->toContain('Speaking in Hansard');
        });

        it('draws the chart after two years', function () {
            states_spec_item('<p>Earlier.</p>', 5, [
                'htype' => 12,
                'speaker_id' => 3040001,
                'hdate' => '2025-06-01',
                'gid' => 'uk.org.publicwhip/nswla/2025-06-01.1.1',
            ]);

            expect(($this->page)())->toContain('Speaking in Hansard');
        });

        it('says when no party is recorded', function () {
            expect(($this->page)())->toContain('Not recorded');
        });

        it('links back to the house\'s members', function () {
            expect(($this->page)())->toContain('<a href="/states/nsw/assembly/members" class="!text-teal-700 !underline hover:!no-underline">Members</a>');
        });

        it('shows their latest speech', function () {
            expect(($this->page)())->toContain('Example Bill 2026', 'I thank the House.', 'href="/states/nsw/assembly/2026-03-05/1#2026-03-05.1.3"');
        });

        it('links to all their speeches', function () {
            expect(($this->page)())->toMatch('~href="/search/\?pid=3004000&amp;pop=1"[^>]*>All speeches by Sam Sample\s~');
        });

        describe('with nothing they said loaded', function () {
            beforeEach(function () {
                Hansard::where('speaker_id', 3040001)->update(['speaker_id' => 0]);
            });

            it('has no link to all their speeches', function () {
                expect(($this->page)())->not->toContain('All speeches by');
            });

            it('gives the house\'s earliest record', function () {
                expect(($this->page)())->toContain('The earliest record we have from the New South Wales Legislative Assembly is 5 March 2026.');
            });

            it('says when the house has none', function () {
                Hansard::where('major', 201)->delete();

                expect(($this->page)())->toContain('Debates from the New South Wales Legislative Assembly haven\'t been loaded.');
            });
        });

        it('answers 404 for no such member', function () {
            expect(MemberPageStubs::get('/states/nsw/members/1')->getStatusCode())->toBe(404);
        });

        it('answers 404 for an oversized ID', function () {
            expect(MemberPageStubs::get('/states/nsw/members/99999999999999999999')->getStatusCode())->toBe(404);
        });
    });
});

describe('GET /states/tas/members/{tasId}', function () {
    beforeEach(function () {
        MemberPageStubs::visitor('', states_spec_enabled_person()->user_id);
        Member::create([
            'member_id' => 9001041,
            'house' => 13,
            'title' => 'Ms',
            'first_name' => 'Tess',
            'last_name' => 'Example',
            'constituency' => 'Sampleton',
            'entered_house' => '2024-03-23',
            'left_house' => '9999-12-31',
            'left_reason' => 'still_in_office',
            'person_id' => 9000104,
        ]);
    });

    it('says why its debates are missing', function () {
        expect(MemberPageStubs::get('/states/tas/members/104')->getContent())->toContain('The Parliament of Tasmania blocks the public from automated archiving of its Hansard records.');
    });
});

describe('GET /states/nsw/members/{nswId}/feed', function () {
    it('answers 404 when signed out', function () {
        expect(MemberPageStubs::get('/states/nsw/members/4000/feed')->getStatusCode())->toBe(404);
    });

    describe('for someone it was turned on for, reading the feed', function () {
        beforeEach(function () {
            MemberPageStubs::visitor('', states_spec_enabled_person()->user_id);
            $this->feed = fn (): Response => MemberPageStubs::get('/states/nsw/members/4000/feed');
        });

        it('is RSS', function () {
            expect(($this->feed)()->headers->get('Content-Type'))->toContain('application/rss+xml');
        });

        it('is well-formed XML', function () {
            expect(simplexml_load_string(($this->feed)()->getContent()))->not->toBeFalse();
        });

        it('names the member in the channel title', function () {
            expect(($this->feed)()->getContent())->toContain('Sam Sample');
        });

        it('has an item per speech', function () {
            expect(($this->feed)()->getContent())->toContain('Example Bill 2026', 'I thank the House.', 'http://localhost/states/nsw/assembly/2026-03-05/1#2026-03-05.1.3');
        });

        it('dates the item in Sydney time', function () {
            expect(($this->feed)()->getContent())->toContain('Thu, 05 Mar 2026 10:24:27 +1100');
        });

        it('answers 404 for no such member', function () {
            expect(MemberPageStubs::get('/states/nsw/members/1/feed')->getStatusCode())->toBe(404);
        });
    });
});

describe('GET /states/nsw/{chamber}', function () {
    it('answers 404 when signed out', function () {
        expect(MemberPageStubs::get('/states/nsw/assembly')->getStatusCode())->toBe(404);
    });

    describe('for someone it was turned on for, at a chamber', function () {
        beforeEach(function () {
            MemberPageStubs::visitor('', states_spec_enabled_person()->user_id);
        });

        it('sends them to the week, showing the chamber', function () {
            expect(MemberPageStubs::get('/states/nsw/assembly')->headers->get('Location'))->toBe('http://localhost/states/nsw/debates?house=assembly');
        });

        it('answers 404 for no such chamber', function () {
            expect(MemberPageStubs::get('/states/nsw/senate')->getStatusCode())->toBe(404);
        });
    });
});

describe('GET /states/nsw/debates', function () {
    it('answers 404 when signed out', function () {
        expect(MemberPageStubs::get('/states/nsw/debates')->getStatusCode())->toBe(404);
    });

    describe('for someone it was turned on for, by week', function () {
        beforeEach(function () {
            MemberPageStubs::visitor('', states_spec_enabled_person()->user_id);
            $this->page = fn (string $query = '?week='.STATES_SPEC_DAY): string => MemberPageStubs::get('/states/nsw/debates'.$query)->getContent();
        });

        it('names the parliament', function () {
            expect(($this->page)())->toContain('NSW Parliament debates for the week of 2 March 2026');
        });

        it('shows the week asked for', function () {
            expect(($this->page)())->toContain('Debates for the week of 2 March 2026</h2>');
        });

        it('shows the state\'s flag', function () {
            expect(($this->page)())->toContain('alt="Flag of New South Wales"');
        });

        it('shows who spoke on a day', function () {
            expect(($this->page)())->toContain('1 member spoke · 1 speech');
        });

        it('links a proceeding to its day', function () {
            expect(($this->page)())->toContain('href="/states/nsw/assembly/'.STATES_SPEC_DAY.'#proceeding-');
        });

        it('says when only the other house sat', function () {
            expect(($this->page)('?house=council&week='.STATES_SPEC_DAY))->toContain('Council did not sit');
        });

        it('answers 404 for no such house', function () {
            expect(MemberPageStubs::get('/states/nsw/debates?house=senate')->getStatusCode())->toBe(404);
        });

        it('answers 404 for a date that isn\'t one', function () {
            expect(MemberPageStubs::get('/states/nsw/debates?week=2026-02-30')->getStatusCode())->toBe(404);
        });
    });
});

describe('GET /states/nsw/{chamber}/members', function () {
    it('answers 404 when signed out', function () {
        expect(MemberPageStubs::get('/states/nsw/assembly/members')->getStatusCode())->toBe(404);
    });

    describe('for someone it was turned on for, listing a chamber\'s members', function () {
        beforeEach(function () {
            MemberPageStubs::visitor('', states_spec_enabled_person()->user_id);
        });

        it('lists sitting members, electorates', function () {
            $page = MemberPageStubs::get('/states/nsw/assembly/members')->getContent();

            expect($page)->toContain('New South Wales Legislative Assembly', 'All New South Wales members', 'Sam Sample', 'Testville');
        });

        it('is as wide as the federal list', function () {
            expect(MemberPageStubs::get('/states/nsw/assembly/members')->getContent())->toContain('mx-auto box-border w-full max-w-[1280px]');
        });

        it('uses New South Wales\' colours', function () {
            expect(MemberPageStubs::get('/states/nsw/assembly/members')->getContent())->toContain('bg-sky-800');
        });

        it('links each member to their profile', function () {
            expect(MemberPageStubs::get('/states/nsw/assembly/members')->getContent())->toContain('href="/states/nsw/members/4000"');
        });

        it('has no Positions column', function () {
            expect(MemberPageStubs::get('/states/nsw/assembly/members')->getContent())->not->toContain('Positions');
        });

        it('links to the chamber\'s debates', function () {
            expect(MemberPageStubs::get('/states/nsw/assembly/members')->getContent())->toContain('href="http://localhost/states/nsw/assembly"');
        });

        it('says "Not recorded" with no party', function () {
            expect(MemberPageStubs::get('/states/nsw/assembly/members')->getContent())->toContain('Not recorded');
        });

        it('shows the party of a member who has one', function () {
            Member::where('member_id', 3040001)->update(['party' => 'Example Party']);

            expect(MemberPageStubs::get('/states/nsw/assembly/members')->getContent())->toContain('Example Party')->not->toContain('Not recorded');
        });

        it('offers no empty party in the filter', function () {
            expect(MemberPageStubs::get('/states/nsw/assembly/members')->getContent())->not->toContain('<option value=""></option>');
        });

        it('offers the list as a CSV', function () {
            $page = MemberPageStubs::get('/states/nsw/assembly/members?q=Sample')->getContent();

            expect($page)->toContain('This data as a spreadsheet', 'Download CSV', 'href="/states/nsw/assembly/members?f=csv&amp;q=Sample"');
        });

        it('leaves the appeal off', function () {
            expect(MemberPageStubs::get('/states/nsw/assembly/members')->getContent())->not->toContain('run by a charity');
        });

        it('names the spreadsheet for the chamber', function () {
            $response = MemberPageStubs::get('/states/nsw/assembly/members?f=csv');

            expect($response->headers->get('Content-Disposition'))->toContain('nsw-assembly-members.csv');
        });

        it('sends each member as a row', function () {
            $response = MemberPageStubs::get('/states/nsw/assembly/members?f=csv');
            ob_start();
            $response->sendContent();

            expect(ob_get_clean())->toContain("\"Person ID\",Name,Party,Electorate\n3004000,\"Sam Sample\",,Testville");
        });

        it('finds a member by name', function () {
            expect(MemberPageStubs::get('/states/nsw/assembly/members?q=Sample')->getContent())->toContain('Sam Sample');
        });

        it('says so when no member matches', function () {
            expect(MemberPageStubs::get('/states/nsw/assembly/members?q=Nobody')->getContent())->toContain('No members match your search.');
        });

        it('keeps the chamber in the filter', function () {
            expect(MemberPageStubs::get('/states/nsw/assembly/members')->getContent())->toContain('action="/states/nsw/assembly/members"');
        });

        it('leaves out members of the other chamber', function () {
            expect(MemberPageStubs::get('/states/nsw/council/members')->getContent())
                ->not->toContain('Sam Sample')
                ->toContain('There are no members to show.');
        });

        it('leaves out members who have left', function () {
            Member::create([
                'member_id' => 3040011,
                'house' => 3,
                'title' => 'Ms',
                'first_name' => 'Pat',
                'last_name' => 'Present',
                'constituency' => 'Otherton',
                'entered_house' => '2023-03-25',
                'left_house' => '9999-12-31',
                'left_reason' => 'still_in_office',
                'person_id' => 3004001,
            ]);
            Member::where('member_id', 3040001)->update(['left_house' => '2024-01-01']);
            $page = MemberPageStubs::get('/states/nsw/assembly/members')->getContent();

            expect($page)->not->toContain('Sam Sample')->toContain('Pat Present');
        });
    });
});

describe('GET /states/nsw/{chamber}/{date}', function () {
    describe('for a visitor who is signed out', function () {
        it('answers 404', function () {
            expect(MemberPageStubs::get('/states/nsw/assembly/'.STATES_SPEC_DAY)->getStatusCode())->toBe(404);
        });
    });

    describe('for someone it was turned on for, reading the contents of a day', function () {
        beforeEach(function () {
            MemberPageStubs::visitor('', states_spec_enabled_person()->user_id);
            $this->page = fn (string $address = '/states/nsw/assembly/'.STATES_SPEC_DAY): string => MemberPageStubs::get($address)->getContent();
        });

        it('answers 200', function () {
            expect(MemberPageStubs::get('/states/nsw/assembly/'.STATES_SPEC_DAY)->getStatusCode())->toBe(200);
        });

        it('shows the house, state and date', function () {
            expect(($this->page)())->toContain('New South Wales Legislative Assembly', 'Thursday 5 March 2026');
        });

        it('marks each proceeding for links', function () {
            expect(($this->page)())->toContain('id="proceeding-');
        });

        it('lists proceedings and linked topics', function () {
            expect(($this->page)())->toContain('Bills', 'Example Bill 2026', 'href="/states/nsw/assembly/2026-03-05/1"');
        });

        it('counts the topic\'s speeches', function () {
            expect(($this->page)())->toContain('1 speech');
        });

        it('leaves speeches to the topic page', function () {
            expect(($this->page)())->not->toContain('I thank the House.');
        });

        it('links back to the house\'s debates', function () {
            expect(($this->page)())->toContain('href="http://localhost/states/nsw/assembly"');
        });

        describe('when the transcript is a draft', function () {
            it('says so', function () {
                Hansard::where('hdate', STATES_SPEC_DAY)->update(['proof' => true]);

                expect(($this->page)())->toContain('proof (draft) Hansard');
            });
        });

        it('has no draft notice when final', function () {
            expect(($this->page)())->not->toContain('proof (draft) Hansard');
        });

        describe('with a day nothing is loaded for', function () {
            it('answers 404', function () {
                expect(MemberPageStubs::get('/states/nsw/assembly/2026-03-06')->getStatusCode())->toBe(404);
            });
        });

        describe('with the other chamber', function () {
            it('answers 404 with nothing loaded', function () {
                expect(MemberPageStubs::get('/states/nsw/council/'.STATES_SPEC_DAY)->getStatusCode())->toBe(404);
            });
        });

        describe('with a chamber that does not exist', function () {
            it('answers 404', function () {
                expect(MemberPageStubs::get('/states/nsw/senate/'.STATES_SPEC_DAY)->getStatusCode())->toBe(404);
            });
        });
    });
});

describe('GET /states/nsw/{chamber}/{date}/{topic}', function () {
    describe('for a visitor who is signed out', function () {
        it('answers 404', function () {
            expect(MemberPageStubs::get('/states/nsw/assembly/'.STATES_SPEC_DAY.'/1')->getStatusCode())->toBe(404);
        });
    });

    describe('for someone it was turned on for, reading a topic', function () {
        beforeEach(function () {
            MemberPageStubs::visitor('', states_spec_enabled_person()->user_id);
            $this->page = fn (string $address = '/states/nsw/assembly/'.STATES_SPEC_DAY.'/1'): string => MemberPageStubs::get($address)->getContent();
        });

        it('answers 200', function () {
            expect(MemberPageStubs::get('/states/nsw/assembly/'.STATES_SPEC_DAY.'/1')->getStatusCode())->toBe(200);
        });

        it('shows house, state and topic', function () {
            expect(($this->page)())->toContain('New South Wales Legislative Assembly', 'Bills', 'Example Bill 2026');
        });

        it('links back to the day', function () {
            expect(($this->page)())->toContain('href="/states/nsw/assembly/2026-03-05"', 'Thursday 5 March 2026');
        });

        it('names the speaker with their electorate', function () {
            expect(($this->page)())->toContain('Sam Sample', '(Testville)');
        });

        it('links the speaker to their profile', function () {
            expect(substr_count(($this->page)(), 'href="/states/nsw/members/4000"'))->toBe(2);
        });

        it('shows the speaker\'s initials', function () {
            expect(($this->page)())->toContain('>SS<');
        });

        it('shows what was said', function () {
            expect(($this->page)())->toContain('I thank the House.');
        });

        it('shows when it was said', function () {
            expect(($this->page)())->toContain('10:24 am');
        });

        it('shows procedural text', function () {
            expect(($this->page)())->toContain('Motion agreed to.');
        });

        it('has no draft notice when final', function () {
            expect(($this->page)())->not->toContain('proof (draft) Hansard');
        });

        describe('when the transcript is a draft', function () {
            it('says so', function () {
                Hansard::where('hdate', STATES_SPEC_DAY)->update(['proof' => true]);

                expect(($this->page)())->toContain('proof (draft) Hansard');
            });
        });

        describe('with topics either side', function () {
            beforeEach(function () {
                $other = fn (int $topic, string $title, int $position) => Hansard::create([
                    'epobject_id' => Epobject::create(['title' => '', 'body' => $title, 'type' => 1])->epobject_id,
                    'gid' => 'uk.org.publicwhip/nswla/'.STATES_SPEC_DAY.'.'.$topic.'.1',
                    'htype' => 11,
                    'speaker_id' => 0,
                    'major' => 201,
                    'minor' => 0,
                    'section_id' => 0,
                    'subsection_id' => 0,
                    'hpos' => $position,
                    'hdate' => STATES_SPEC_DAY,
                    'htime' => null,
                    'source_url' => '',
                    'proof' => false,
                ]);
                $other(2, 'Second topic', 10);
            });

            it('links to the next topic', function () {
                expect(($this->page)())->toContain('href="/states/nsw/assembly/2026-03-05/2"', 'Second topic');
            });

            it('has no link to a topic before the first', function () {
                expect(($this->page)())->not->toContain('rel="prev"');
            });
        });

        describe('with a topic nothing is loaded for', function () {
            it('answers 404', function () {
                expect(MemberPageStubs::get('/states/nsw/assembly/'.STATES_SPEC_DAY.'/9')->getStatusCode())->toBe(404);
            });
        });

        describe('with the other chamber', function () {
            it('answers 404 with nothing loaded', function () {
                expect(MemberPageStubs::get('/states/nsw/council/'.STATES_SPEC_DAY.'/1')->getStatusCode())->toBe(404);
            });
        });
    });
});

describe('GET /states/nsw/members/{nswId} for someone who was also a federal member', function () {
    beforeEach(function () {
        Member::create(['member_id' => 97401, 'house' => 1, 'first_name' => 'Pat', 'last_name' => 'Linked', 'constituency' => 'Federalton', 'entered_house' => '2007-11-24', 'left_house' => '2013-09-07', 'person_id' => 10555]);
        Member::create(['member_id' => 3040021, 'house' => 3, 'first_name' => 'Pat', 'last_name' => 'Linked', 'constituency' => 'Exampleton', 'entered_house' => '2015-03-28', 'left_house' => '9999-12-31', 'left_reason' => 'still_in_office', 'person_id' => 10555]);
        MemberPageStubs::visitor('', states_spec_enabled_person()->user_id);
        $this->page = fn (): string => MemberPageStubs::get('/states/nsw/members/4002')->getContent();
    });

    it('answers 200', function () {
        expect(MemberPageStubs::get('/states/nsw/members/4002')->getStatusCode())->toBe(200);
    });

    it('heads the profile with the state term', function () {
        expect(($this->page)())->toContain('Pat Linked', 'Exampleton');
    });

    it('lists the federal seat in the history', function () {
        expect(($this->page)())->toContain('Electorate history', 'Federalton');
    });

    it('links to the federal profile', function () {
        expect(($this->page)())->toContain('Pat Linked in the Australian Parliament');
    });
});

describe('GET /states/nsw/members/{nswId} for someone with a photo from the Australian Parliament', function () {
    beforeEach(function () {
        $this->photo = FILEIMAGEPATH.'mps/97406.jpg';
        file_put_contents($this->photo, 'not a real photo');
        Member::create(['member_id' => 97406, 'house' => 1, 'first_name' => 'Pia', 'last_name' => 'Pictured', 'constituency' => 'Photoville', 'entered_house' => '2007-11-24', 'left_house' => '2013-09-07', 'person_id' => 97406]);
        Member::create(['member_id' => 3040061, 'house' => 3, 'first_name' => 'Pia', 'last_name' => 'Pictured', 'constituency' => 'Picturetown', 'entered_house' => '2019-03-23', 'left_house' => '9999-12-31', 'left_reason' => 'still_in_office', 'person_id' => 97406]);
        MemberPageStubs::visitor('', states_spec_enabled_person()->user_id);
    });

    afterEach(function () {
        unlink($this->photo);
    });

    it('shows their photo', function () {
        expect(MemberPageStubs::get('/states/nsw/members/4006')->getContent())->toContain('src="/images/mps/97406.jpg"')->not->toContain('We\'re missing a photo!');
    });

    it('asks for a photo when there is none', function () {
        expect(MemberPageStubs::get('/states/nsw/members/4000')->getContent())->toContain('We\'re missing a photo!');
    });
});

describe('GET /states/nsw/assembly/members with a member whose end is unknown', function () {
    it('leaves them out of current members', function () {
        Member::create(['member_id' => 3040091, 'house' => 3, 'first_name' => 'Una', 'last_name' => 'Unknown', 'constituency' => 'Nowhere', 'entered_house' => '1000-01-01', 'left_house' => '9999-12-31', 'left_reason' => 'unknown', 'person_id' => 3004009]);
        MemberPageStubs::visitor('', states_spec_enabled_person()->user_id);
        $page = MemberPageStubs::get('/states/nsw/assembly/members')->getContent();

        expect($page)->toContain('Sam Sample')->not->toContain('Una Unknown');
    });
});

describe('GET /states/nsw/assembly/members with a photo for a member', function () {
    beforeEach(function () {
        $this->photo = FILEIMAGEPATH.'mps/3004000.jpg';
        file_put_contents($this->photo, 'not a real photo');
        MemberPageStubs::visitor('', states_spec_enabled_person()->user_id);
        $this->page = fn (): string => MemberPageStubs::get('/states/nsw/assembly/members')->getContent();
    });

    afterEach(function () {
        unlink($this->photo);
    });

    it('shows the photo', function () {
        expect(($this->page)())->toContain('src="/images/mps/3004000.jpg"');
    });

    it('has no Positions column', function () {
        expect(($this->page)())->not->toContain('Positions');
    });
});

describe('GET /states/nsw/assembly/{date}/{n} with a photo for the speaker', function () {
    beforeEach(function () {
        $this->photo = FILEIMAGEPATH.'mps/3004000.jpg';
        file_put_contents($this->photo, 'not a real photo');
        MemberPageStubs::visitor('', states_spec_enabled_person()->user_id);
    });

    afterEach(function () {
        unlink($this->photo);
    });

    it('shows the photo beside their speech', function () {
        expect(MemberPageStubs::get('/states/nsw/assembly/2026-03-05/1')->getContent())->toContain('src="/images/mps/3004000.jpg"');
    });
});

describe('GET /states/nsw/assembly/{date}/{n} with no photo for the speaker', function () {
    it('shows their initials', function () {
        MemberPageStubs::visitor('', states_spec_enabled_person()->user_id);

        expect(MemberPageStubs::get('/states/nsw/assembly/2026-03-05/1')->getContent())->toContain('>SS<');
    });
});

describe('the ACT\'s pages', function () {
    beforeEach(function () {
        Member::create([
            'member_id' => 10009001,
            'house' => 15,
            'title' => 'Ms',
            'first_name' => 'Cara',
            'last_name' => 'Capital',
            'constituency' => 'Examplebrook',
            'entered_house' => '2024-10-19',
            'left_house' => '9999-12-31',
            'left_reason' => 'still_in_office',
            'person_id' => 10000900,
        ]);
        MemberPageStubs::visitor('', states_spec_enabled_person()->user_id);
    });

    it('show a member\'s page', function () {
        expect(MemberPageStubs::get('/states/act/members/900')->getContent())->toContain('>Cara Capital</h1>', '>Examplebrook<');
    });

    it('list the members', function () {
        expect(MemberPageStubs::get('/states/act/assembly/members')->getContent())->toContain('href="/states/act/members/900"');
    });

    it('link no Assembly page for a member', function () {
        expect(MemberPageStubs::get('/states/act/members/900')->getContent())->not->toContain('web page for Cara Capital');
    });
});

describe('the Northern Territory\'s pages', function () {
    beforeEach(function () {
        Member::create([
            'member_id' => 6009001,
            'house' => 9,
            'title' => '',
            'first_name' => 'Tess',
            'last_name' => 'Territory',
            'constituency' => 'Exampletown',
            'entered_house' => '2024-08-24',
            'left_house' => '9999-12-31',
            'left_reason' => 'still_in_office',
            'person_id' => 6000900,
        ]);
        MemberPageStubs::visitor('', states_spec_enabled_person()->user_id);
    });

    it('ask for profiles on a member page', function () {
        expect(MemberPageStubs::get('/states/nt/members/900')->getContent())->toContain('Are you from the Northern Territory?');
    });

    it('ask for profiles on the members list', function () {
        expect(MemberPageStubs::get('/states/nt/assembly/members')->getContent())->toContain('Are you from the Northern Territory?');
    });

    it('are the only ones that ask', function () {
        expect(MemberPageStubs::get('/states/nsw/members/4000')->getContent())->not->toContain('Are you from the Northern Territory?');
    });

    it('mark a member page manual only', function () {
        expect(MemberPageStubs::get('/states/nt/members/900')->getContent())->toContain('popovertarget="manual-nt"');
    });

    it('say why on a member page', function () {
        expect(MemberPageStubs::get('/states/nt/members/900')->getContent())->toContain('<strong>Manual only.</strong>');
    });

    it('mark the debates manual only', function () {
        expect(MemberPageStubs::get('/states/nt/debates')->getContent())->toContain('popovertarget="manual-nt"');
    });

    it('say why on the debates', function () {
        expect(MemberPageStubs::get('/states/nt/debates')->getContent())->toContain('<strong>Manual only.</strong>');
    });

    it('are the only manual ones', function () {
        expect(MemberPageStubs::get('/states/nsw/debates')->getContent())->not->toContain('Manual only');
    });
});

describe('Tasmania with members only', function () {
    beforeEach(function () {
        Member::create([
            'member_id' => 9009001,
            'house' => 13,
            'title' => 'Ms',
            'first_name' => 'Teresa',
            'last_name' => 'Sample',
            'constituency' => 'Examplebrook',
            'entered_house' => '2024-03-23',
            'left_house' => '9999-12-31',
            'left_reason' => 'still_in_office',
            'person_id' => 9000900,
        ]);
        MemberPageStubs::visitor('', states_spec_enabled_person()->user_id);
    });

    it('links members without offering chamber debates', function () {
        expect(MemberPageStubs::get('/states/tas/assembly/members')->getContent())
            ->toContain('href="/states/tas/members/900"')
            ->not->toContain('/states/tas/assembly"');
    });

    it('shows the member and their appearances', function () {
        expect(MemberPageStubs::get('/states/tas/members/900')->getContent())->toContain('>Teresa Sample</h1>', 'Most recent appearances');
    });

    it('leaves debates and the feed off the page', function (string $address) {
        expect(MemberPageStubs::get('/states/tas/members/900')->getContent())->not->toContain($address);
    })->with(['/states/tas/assembly"', '/states/tas/members/900/feed']);

    it('returns 404 for unavailable debate and feed pages', function (string $path) {
        expect(MemberPageStubs::get('/states/tas/'.$path)->getStatusCode())->toBe(404);
    })->with(['assembly', 'council', 'debates', 'members/900/feed']);
});
