<?php

/**
 * @file
 * The error pages Laravel's routes answer with, and Apache's not found page, between a stand-in legacy header and
 * footer.
 */

require_once __DIR__ . '/../../bootstrap.php';

use OpenAustralia\TWFY\Auth\ErrorPage;
use OpenAustralia\TWFY\Http\LegacyLayout;

uses(TransactionalTestCase::class);

beforeEach(function () {
    twfy_laravel()->bind(LegacyLayout::class, fn () => new class extends LegacyLayout {

        public function top(string $page, array $metadata = []): string {
            return "[top:$page:" . ($metadata['title'] ?? '') . ']';
        }

        public function bottom(): string {
            return '[bottom]';
        }

    });
});

afterEach(function () {
    twfy_laravel()->offsetUnset(LegacyLayout::class);
});

describe('ErrorPage::render()', function () {
    dataset('statuses', [
        'not found' => [404, 'Page not found'],
        'expired' => [419, 'This page has expired'],
        'anything else' => [500, 'Sorry, something went wrong'],
    ]);

    it('titles the page for the status', function (int $status, string $title) {
        expect((new ErrorPage())->render($status))->toContain('>' . $title . '</h2>');
    })->with('statuses');

    it('names it in the browser title', function () {
        expect((new ErrorPage())->render(404))->toContain('[top:home:Page not found]');
    });

    it('draws it inside the page', function () {
        expect((new ErrorPage())->render(404))->toMatch('/\A\[top:.*\[bottom\]\s*\z/s');
    });

    describe('when not found', function () {
        it('links to the search', function () {
            expect((new ErrorPage())->render(404))->toContain('href="/search/"');
        });

        it('asks to hear about broken links', function () {
            expect((new ErrorPage())->render(404))->toContain('href="/contact/"');
        });
    });

    it('gives other errors no advice', function () {
        expect((new ErrorPage())->render(419))->not->toContain('href="/search/"');
    });
});
