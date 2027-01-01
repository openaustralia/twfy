<?php

/**
 * @file
 * The search page at /search, through Laravel's routes. Search itself is off here, as XAPIANDB is not set.
 */

require_once __DIR__.'/../../../bootstrap.php';
require_once __DIR__.'/../../../../www/includes/utility.php';
require_once __DIR__.'/../../Support/MemberPageStubs.php';

use OpenAustralia\TWFY\Features\UserFeatures;
use OpenAustralia\TWFY\Models\Member;

uses(TransactionalTestCase::class);

/**
 * Saves a member with a made-up name.
 */
function search_page_spec_member(int $id, int $house, string $last): Member
{
    return Member::create([
        'member_id' => $id,
        'house' => $house,
        'title' => '',
        'first_name' => 'Quentin',
        'last_name' => $last,
        'constituency' => 'Testville',
        'party' => 'Example Party',
        'entered_house' => '2030-01-01',
        'left_house' => '9999-12-31',
        'person_id' => $id + 100,
    ]);
}

describe('GET /search', function () {
    beforeEach(function () {
        MemberPageStubs::bind();
        $this->page = fn (string $query): string => MemberPageStubs::get('/search/'.$query)->getContent();
    });

    afterEach(function () {
        MemberPageStubs::restoreVisitor();
        laravel_spec_new_request();
    });

    describe('without words', function () {
        it('gives tips on searching', function () {
            expect(($this->page)(''))->toContain('Tips for searching');
        });
    });

    describe('with a date', function () {
        it('goes to that day', function () {
            expect(MemberPageStubs::get('/search/?s=4+March+2036')->headers->get('Location'))->toBe('http://localhost/hansard?d=2036-03-04');
        });
    });

    describe('with words', function () {
        it('offers the federal houses', function () {
            expect(($this->page)('?s=budget'))->toContain('value="federal-senate"');
        });

        it('offers no state', function () {
            expect(($this->page)('?s=budget'))->not->toContain('value="nsw"');
        });

        it('keeps the houses chosen', function () {
            expect(($this->page)('?s=budget&in[]=federal-senate'))->toContain('value="federal-senate" checked');
        });

        it('names a feed of the houses chosen', function () {
            expect(($this->page)('?s=budget&in[]=federal-senate'))->toContain('[rss:search/rss/?s=budget&in%5B0%5D=federal-senate]');
        });

        it('keeps an old filter', function (string $query, string $input) {
            expect(($this->page)('?s=budget&'.$query))->toContain($input);
        })->with([
            'section' => ['section=senate', '<input type="hidden" name="section" value="senate">'],
            'maj' => ['maj=senate', '<input type="hidden" name="section" value="senate">'],
            'groupby' => ['groupby=speech', '<input type="hidden" name="groupby" value="speech">'],
        ]);

        it('drops a malformed filter', function () {
            expect(($this->page)('?s=budget&section=sen%22ate'))->not->toContain('name="section"');
        });

        it('says search is off', function () {
            expect(($this->page)('?s=budget'))->toContain('isn’t available');
        });

        it('finds a federal member by name', function () {
            search_page_spec_member(900001, 1, 'Zyxspec');
            expect(($this->page)('?s=zyxspec'))->toContain('Quentin Zyxspec');
        });

        it('leaves out a state member', function () {
            search_page_spec_member(900002, 3, 'Zyxspec');
            expect(($this->page)('?s=zyxspec'))->not->toContain('Quentin Zyxspec');
        });

        it('offers a postcode lookup', function () {
            expect(($this->page)('?s=2000'))->toContain('/mp/?pc=2000');
        });
    });

    describe('with a description of the search', function () {
        // Only an index can describe a search, so the view is given a description here.
        beforeEach(fn () => view()->composer('search.index', fn ($view) => $view->with('description', 'containing budget')));

        afterEach(fn () => view()->getDispatcher()->forget('composing: search.index'));

        it('offers to compare speakers', function (string $query) {
            expect(($this->page)($query))->toContain('Who says this the most?');
        })->with(['anyone' => '?s=budget', 'two people' => '?s=budget+speaker:900101+speaker:900102']);

        it('does not offer that for one person', function (string $query) {
            search_page_spec_member(900001, 1, 'Zyxspec');
            expect(($this->page)($query))->toContain('Get an email alert')->not->toContain('Who says this the most?');
        })->with(['by pid' => '?s=budget&pid=900101', 'by speaker' => '?s=budget+speaker:900101']);
    });

    describe('with o=p', function () {
        it('keeps the view when houses change', function () {
            expect(($this->page)('?s=budget&o=p'))->toContain('<input type="hidden" name="o" value="p">');
        });

        it('chooses the house an old link gives', function (string $house, string $key) {
            expect(($this->page)("?s=budget&o=p&house=$house"))->toContain('value="'.$key.'" checked');
        })->with([['1', 'federal-representatives'], ['2', 'federal-senate']]);

        it('says search is off', function () {
            expect(($this->page)('?s=budget&o=p'))->toContain('isn’t available');
        });

        it('keeps the view in the search box', function () {
            expect(substr_count(($this->page)('?s=budget&o=p'), '<input type="hidden" name="o" value="p">'))->toBe(2);
        });

        it('searches everywhere without the old house', function () {
            expect(($this->page)('?s=budget&o=p&house=2'))->toContain('search?s=budget&amp;o=p" class="text-sm font-semibold">Search everywhere');
        });
    });

    describe('with state parliaments on', function () {
        beforeEach(function () {
            UserFeatures::setSite(UserFeatures::STATE_PARLIAMENTS, true);
        });

        it('offers the loaded states', function () {
            expect(($this->page)('?s=budget'))->toContain('value="nsw-council"');
        });

        it('finds a state member by name', function () {
            search_page_spec_member(900002, 3, 'Zyxspec');
            expect(($this->page)('?s=zyxspec'))->toContain('Quentin Zyxspec');
        });
    });
});
