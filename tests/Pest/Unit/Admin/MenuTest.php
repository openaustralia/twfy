<?php

/**
 * @file
 * The admin drawer's sections, and the menu of pages in each.
 */

require_once __DIR__.'/../../../bootstrap.php';
require_once __DIR__.'/../../../../www/includes/data.php';
require_once __DIR__.'/../../Support/UrlStandIn.php';

use OpenAustralia\TWFY\Admin\Menu;

/**
 * The links marked as current, as their title and aria-current value.
 *
 * @param  list<array<string, string|null>>  $links
 * @return array<string, string>
 */
function admin_menu_current(array $links): array
{
    return array_filter(array_column($links, 'current', 'title'));
}

describe('Menu::sections()', function () {
    it('lists Home, Reports and Admin', function () {
        expect(array_column((new Menu(new DATA, 'home'))->sections(), 'title'))->toBe(['Home', 'Reports', 'Admin']);
    });

    it('marks where you are', function (string $page, array $current) {
        expect(admin_menu_current((new Menu(new DATA, $page))->sections()))->toBe($current);
    })->with([
        'a public page' => ['home', []],
        'the admin home page' => ['admin_home', ['Home' => 'page']],
        'a report' => ['admin_downloads', ['Reports' => 'true']],
        'a page below another' => ['admin_user', ['Admin' => 'true']],
    ]);
});

describe('Menu::pages()', function () {
    it('lists only the pages in the section', function () {
        expect(array_column((new Menu(new DATA, 'admin_features'))->pages(), 'title'))
            ->toBe(['General statistics', 'Users', 'Features', 'Email alerts', 'Manage glossary entries', 'Review pending glossary entries']);
    });

    it('is empty outside a section', function () {
        expect((new Menu(new DATA, 'admin_home'))->pages())->toBe([]);
    });

    it('marks the page you are on', function () {
        expect(admin_menu_current((new Menu(new DATA, 'admin_proof'))->pages()))->toBe(['Import status' => 'page']);
    });

    it('marks the page above the one you are on', function () {
        expect(admin_menu_current((new Menu(new DATA, 'admin_proof_year'))->pages()))->toBe(['Import status' => 'true']);
    });
});

describe('the pages in metadata.php', function () {
    it('are each in a section', function () {
        $pages = (fn () => array_keys(array_filter($this->page, fn (array $page) => ($page['parent'] ?? '') === 'admin')))->call(new Metadata);
        $missing = array_filter($pages, fn (string $page) => $page !== 'admin_home' && (new Menu(new DATA, $page))->section() === null);

        expect(array_values($missing))->toBe([]);
    });
});
