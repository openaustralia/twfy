<?php

/**
 * @file
 * The menu under a signed-in person's name. Uses a fictional name.
 */

require_once __DIR__.'/../../../bootstrap.php';
require_once __DIR__.'/../../Support/ViewTestCase.php';

uses(ViewTestCase::class);

beforeEach(function () {
    $this->menu = fn (bool $current = false) => $this->view('layout.user-menu', [
        'name' => 'Ada <b>',
        'detailsUrl' => '/account/',
        'logoutUrl' => '/user/logout/?ret=%2Fhelp%2F&a=1',
        'current' => $current,
    ]);
});

describe('layout.user-menu', function () {
    it('escapes the name', function () {
        ($this->menu)()->assertSee('Ada &lt;b&gt;', false);
    });

    it('links to their details, then log out', function () {
        ($this->menu)()->assertSeeInOrder(['href="/account/"', 'My details', 'href="/user/logout/?ret=%2Fhelp%2F&amp;a=1"', 'Log out'], false);
    });

    it('starts closed', function () {
        ($this->menu)()->assertDontSee('open>', false);
    });

    it('marks their details page as current', function () {
        ($this->menu)(true)->assertSee('aria-current="page"', false);
    });

    it('marks nothing on other pages', function () {
        ($this->menu)()->assertDontSee('aria-current', false);
    });
});
