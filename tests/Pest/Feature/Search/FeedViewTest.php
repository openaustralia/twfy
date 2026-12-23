<?php

/**
 * @file
 * The search.feed view, a search's results as RSS. Uses made-up results.
 */

require_once __DIR__ . '/../../../bootstrap.php';
require_once __DIR__ . '/../../Support/ViewTestCase.php';

uses(ViewTestCase::class);

/**
 * Renders the feed with one made-up result, or none.
 */
function search_feed_view_spec(int $total = 1): \Illuminate\Testing\TestView {
    $items = $total > 0 ? collect([[
        'title' => 'Budget & Tax (4 Mar 2036)',
        'link' => 'http://localhost/debates/?id=2036-03-04.1.1&s=budget',
        'description' => 'Robin Example: the <b>budget</b> &amp; more',
    ]]) : collect();

    return test()->view('search.feed', [
        'short' => 'budget',
        'link' => 'http://localhost/search?s=budget',
        'total' => $total,
        'start' => 21,
        'perPage' => 20,
        'items' => $items,
    ]);
}

describe('search.feed', function () {
    it('escapes the title', function () {
        search_feed_view_spec()->assertSee('<title>Budget &amp; Tax (4 Mar 2036)</title>', false);
    });

    it('escapes the link', function () {
        search_feed_view_spec()->assertSee('2036-03-04.1.1&amp;s=budget', false);
    });

    it('escapes the description once', function () {
        search_feed_view_spec()->assertSee('the &lt;b&gt;budget&lt;/b&gt; &amp;amp; more', false);
    });

    it('counts the results', function () {
        search_feed_view_spec()->assertSee('<openSearch:totalResults>1</openSearch:totalResults>', false);
    });

    it('gives the first result\'s place', function () {
        search_feed_view_spec()->assertSee('<openSearch:startIndex>21</openSearch:startIndex>', false);
    });

    describe('without results', function () {
        it('gives no first place', function () {
            search_feed_view_spec(0)->assertDontSee('startIndex', false);
        });

        it('has no items', function () {
            search_feed_view_spec(0)->assertDontSee('<item>', false);
        });
    });
});
