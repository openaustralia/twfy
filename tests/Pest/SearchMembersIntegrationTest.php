<?php

/**
 * @file
 * The people who match a search, as the search page lists them. Uses fictional members.
 */

require_once __DIR__.'/../bootstrap.php';
require_once __DIR__.'/../../www/includes/utility.php';
require_once __DIR__.'/../../www/includes/postcode.php';
require_once __DIR__.'/../../www/includes/easyparliament/member.php';
require_once __DIR__.'/../../www/includes/easyparliament/search.php';
require_once __DIR__.'/Support/MemberFixtures.php';

use OpenAustralia\TWFY\Features\UserFeatures;

uses(TransactionalTestCase::class);

// The search page builds links with the URL class, which other specs also stand in for.
if (! class_exists('URL')) {
    /**
     * Minimal URL stand-in.
     */
    class URL
    {
        public function __construct(private string $page) {}

        /**
         * @param  array<string, string>  $params
         *                                         Query values.
         */
        public function insert(array $params): void {}

        public function generate(string $type = ''): string
        {
            return '/'.$this->page.'/';
        }
    }
}

/**
 * What the search page prints for the people matching a name.
 */
function search_members_html(string $name): string
{
    ob_start();
    find_members(['s' => $name]);

    return (string) ob_get_clean();
}

beforeEach(function () {
    $this->legacyParties = $GLOBALS['parties'] ?? null;
    $GLOBALS['parties'] = [];
    MemberFixtures::term(97701, ['first_name' => 'Quill', 'last_name' => 'Searchable', 'left_house' => '2019-03-23', 'left_reason' => 'retired']);
    MemberFixtures::term(3977011, ['person_id' => 97701, 'house' => 3, 'first_name' => 'Quill', 'last_name' => 'Searchable', 'constituency' => 'Testville', 'entered_house' => '2019-05-01']);
    MemberFixtures::term(3977021, ['person_id' => 3977020, 'house' => 3, 'first_name' => 'Stella', 'last_name' => 'Searchable', 'constituency' => 'Teston']);
});

afterEach(function () {
    $GLOBALS['parties'] = $this->legacyParties;
});

describe('find_members()', function () {
    describe('with the State parliaments feature on', function () {
        beforeEach(function () {
            UserFeatures::setSite(UserFeatures::STATE_PARLIAMENTS, true);
        });

        it('lists someone who sat in two parliaments once', function () {
            expect(substr_count(search_members_html('Quill Searchable'), '<strong>Quill Searchable</strong>'))->toBe(1);
        });

        it('heads them with their federal profile', function () {
            expect(search_members_html('Quill Searchable'))->toContain('href="/mp/"');
        });

        it('links to their state profile', function () {
            expect(search_members_html('Quill Searchable'))->toContain('also in the <a href="/states/nsw/members/97701">New South Wales Parliament</a>');
        });

        it('links someone who only sat in a state to their state profile', function () {
            expect(search_members_html('Stella Searchable'))->toContain('<a href="/states/nsw/members/97702"><strong>Stella Searchable</strong></a>');
        });

        it('sends a state member to their speeches', function () {
            expect(search_members_html('Stella Searchable'))->toContain('<a href="/states/nsw/members/97702#hansard">View recent appearances</a>');
        });

        it('does not send a state member to the senator page', function () {
            expect(search_members_html('Stella Searchable'))->not->toContain('href="/senator/');
        });
    });

    describe('with the State parliaments feature off', function () {
        it('leaves out the link to the state profile', function () {
            expect(search_members_html('Quill Searchable'))->not->toContain('also in the');
        });

        it('leaves out someone who only sat in a state', function () {
            expect(search_members_html('Stella Searchable'))->toBe('');
        });
    });
});

describe('find_constituency()', function () {
    it('names the member for an electorate', function () {
        MemberFixtures::term(97703, ['first_name' => 'Ellie', 'last_name' => 'Example', 'constituency' => 'Searchville']);
        ob_start();
        find_constituency(['s' => 'Searchville']);
        expect((string) ob_get_clean())->toContain('<strong>Ellie Example</strong>');
    });
});
