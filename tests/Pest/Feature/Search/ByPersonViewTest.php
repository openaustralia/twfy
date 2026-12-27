<?php

/**
 * @file
 * The search.by-person partial, which lists who says the words searched for the most. Uses made-up members.
 */

require_once __DIR__ . '/../../../bootstrap.php';
require_once __DIR__ . '/../../Support/ViewTestCase.php';

use Illuminate\Support\Carbon;
use OpenAustralia\TWFY\Models\Member;
use OpenAustralia\TWFY\Search\UseByPerson;

uses(ViewTestCase::class);

/**
 * Renders the partial for one made-up person, who spoke from $first to $last.
 */
function by_person_view_spec(string $first = '2032-02-01', string $last = '2036-03-05', int $unattributed = 0, bool $limitReached = false): \Illuminate\Testing\TestView {
    $member = new Member(['person_id' => 97900, 'house' => 1, 'title' => '', 'first_name' => 'Robin', 'last_name' => 'Example', 'party' => 'Example Party', 'constituency' => 'Test Ville']);
    $member->setRelation('currentOffices', collect());
    $people = collect([['member' => $member, 'speeches' => 1234, 'first' => Carbon::parse($first), 'last' => Carbon::parse($last)]]);

    return test()->view('search.by-person', [
        'byPerson' => new UseByPerson($people, $unattributed, $limitReached),
        'description' => "containing the words 'budget'",
    ]);
}

describe('search.by-person', function () {
    it('names the person', function () {
        by_person_view_spec()->assertSee('Robin Example');
    });

    it('links to their speeches', function () {
        by_person_view_spec()->assertSee('pid=97900', false);
    });

    it('counts their speeches', function () {
        by_person_view_spec()->assertSee('1,234');
    });

    it('gives the months they spoke', function () {
        by_person_view_spec()->assertSee('Feb 2032 – Mar 2036');
    });

    it('gives one month once', function () {
        by_person_view_spec('2036-03-04', '2036-03-05')->assertDontSee('– Mar 2036');
    });

    it('marks the view chosen', function () {
        by_person_view_spec()->assertSee('<span aria-current="true" class="rounded bg-white px-3 py-1.5 font-semibold shadow">Use by person</span>', false);
    });

    describe('with unattributed matches', function () {
        it('counts them apart', function () {
            by_person_view_spec(unattributed: 5)->assertSee('Headings, procedural text and unknown speakers');
        });
    });

    describe('without unattributed matches', function () {
        it('leaves out their row', function () {
            by_person_view_spec()->assertDontSee('Headings, procedural text');
        });
    });

    describe('at the limit', function () {
        it('says only some were counted', function () {
            by_person_view_spec(limitReached: true)->assertSee('Only the latest 10,000 speeches are counted.');
        });
    });
});
