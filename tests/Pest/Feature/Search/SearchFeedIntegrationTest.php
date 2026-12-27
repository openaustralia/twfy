<?php

/**
 * @file
 * The search RSS feed at /search/rss/, through Laravel's routes. Search itself is off here, as XAPIANDB is not set.
 */

require_once __DIR__ . '/../../../bootstrap.php';
require_once __DIR__ . '/../../../../www/includes/utility.php';
require_once __DIR__ . '/../../Support/MemberPageStubs.php';

uses(TransactionalTestCase::class);

describe('GET /search/rss/', function () {
    beforeEach(function () {
        MemberPageStubs::bind();
        $this->feed = fn (string $query): string => MemberPageStubs::get('/search/rss/' . $query)->getContent();
    });

    afterEach(function () {
        MemberPageStubs::restoreVisitor();
        laravel_spec_new_request();
    });

    describe('without words', function () {
        it('is not found', function () {
            expect(MemberPageStubs::get('/search/rss/')->getStatusCode())->toBe(404);
        });
    });

    describe('with words', function () {
        it('is an RSS feed', function () {
            expect(MemberPageStubs::get('/search/rss/?s=budget')->headers->get('Content-Type'))->toBe('application/rss+xml; charset=UTF-8');
        });

        it('names the search', function () {
            expect(($this->feed)('?s=budget'))->toContain('<title>Search: budget (OpenAustralia.org)</title>');
        });

        it('escapes the words', function () {
            expect(($this->feed)('?s=tax%26spend'))->toContain('Search: tax&amp;spend');
        });

        it('links to the search page', function () {
            expect(($this->feed)('?s=budget'))->toContain('<link>http://localhost/search?s=budget</link>');
        });

        it('answers at the old file', function () {
            expect(($this->feed)('index.php?s=budget'))->toContain('Search: budget');
        });
    });

    describe('with a person only', function () {
        it('is a feed', function () {
            expect(MemberPageStubs::get('/search/rss/?pid=97901')->getStatusCode())->toBe(200);
        });
    });

    describe('with n=', function () {
        it('sets the page size', function (string $n, int $size) {
            expect(($this->feed)('?s=budget&n=' . $n))->toContain("<openSearch:itemsPerPage>$size</openSearch:itemsPerPage>");
        })->with([
            'a number' => ['50', 50],
            'too many' => ['5000', 1000],
            'zero' => ['0', 20],
            'not a number' => ['ten', 20],
        ]);
    });
});
