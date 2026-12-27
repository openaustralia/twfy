<?php

/**
 * @file
 * The admin menu's drawer, and the button in the site menu that opens it.
 */

require_once __DIR__.'/../../../bootstrap.php';
require_once __DIR__.'/../../Support/ViewTestCase.php';

uses(ViewTestCase::class);

beforeEach(function () {
    $this->view = $this->view('layout.admin-menu', [
        'sections' => [
            ['title' => 'Home', 'url' => '/admin/', 'icon' => 'home', 'current' => 'page'],
            ['title' => 'Reports <b>', 'url' => '/admin/searches.php?a=1&b=2', 'icon' => 'search', 'current' => null],
        ],
    ]);
});

describe('layout.admin-menu', function () {
    it('names the menu for screen readers', function () {
        $this->view->assertSee('aria-label="Admin menu"', false);
    });

    it('links each section', function () {
        $this->view->assertSee('href="/admin/searches.php?a=1&amp;b=2"', false);
    });

    it('escapes a title', function () {
        $this->view->assertSee('Reports &lt;b&gt;', false);
    });

    it('marks the page you are on', function () {
        $this->view->assertSee('aria-current="page"', false);
    });

    it('marks only that page', function () {
        expect(substr_count((string) $this->view, 'aria-current="page"'))->toBe(1);
    });

    it('hides its icons from screen readers', function () {
        expect(substr_count((string) $this->view, 'aria-hidden="true"'))->toBe(4);
    });

    it('names the button that opens it', function () {
        $this->view->assertSee('aria-label="Open admin menu"', false);
    });

    it('names the button that closes it', function () {
        $this->view->assertSee('aria-label="Close admin menu"', false);
    });

    it('is a dialog, closed until asked for', function () {
        expect((string) $this->view)->toMatch('/<dialog id="admin-menu"(?![^>]* open)[^>]*>/');
    });
});
