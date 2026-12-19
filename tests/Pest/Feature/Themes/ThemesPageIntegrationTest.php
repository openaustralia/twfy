<?php

/**
 * @file
 * The debate themes page at /themes, through Laravel's routes. Uses fictional people and made-up themes.
 */

require_once __DIR__ . '/../../../bootstrap.php';
require_once __DIR__ . '/../../../../www/includes/utility.php';
require_once __DIR__ . '/../../Support/MemberPageStubs.php';

use OpenAustralia\TWFY\Features\UserFeatures;
use OpenAustralia\TWFY\Models\DebateTheme;
use OpenAustralia\TWFY\Models\User;

uses(TransactionalTestCase::class);

/**
 * A person with the themes page turned on, or off.
 */
function themes_page_spec_person(bool $enabled): User {
    $person = User::create([
        'firstname' => 'Ada',
        'lastname' => 'Themespec',
        'email' => ($enabled ? 'on' : 'off') . '.themespec@example.test',
        'status' => 'User',
        'password' => 'a-hash',
    ]);
    if ($enabled) {
        UserFeatures::setOverride($person, UserFeatures::THEMES, true);
    }
    return $person;
}

beforeEach(function () {
    MemberPageStubs::bind();
    DebateTheme::create(['major' => 101, 'month' => '2036-02-01', 'rank' => 1, 'phrase' => 'old theme', 'label' => 'old theme', 'score' => 1, 'sitting_days' => 2]);
    DebateTheme::create(['major' => 101, 'month' => '2036-03-01', 'rank' => 1, 'phrase' => 'cost of living', 'label' => 'cost of living', 'score' => 1, 'sitting_days' => 3]);
});

afterEach(function () {
    MemberPageStubs::restoreVisitor();
    laravel_spec_new_request();
});

describe('GET /themes', function () {
    describe('for a visitor who is signed out', function () {
        it('answers 404', function () {
            expect(MemberPageStubs::get('/themes')->getStatusCode())->toBe(404);
        });
    });

    describe('for an ordinary user', function () {
        it('answers 404', function () {
            MemberPageStubs::visitor('', themes_page_spec_person(false)->user_id);

            expect(MemberPageStubs::get('/themes')->getStatusCode())->toBe(404);
        });
    });

    describe('for a user it was turned on for', function () {
        beforeEach(function () {
            MemberPageStubs::visitor('', themes_page_spec_person(true)->user_id);
            $this->response = MemberPageStubs::get('/themes');
        });

        it('answers 200', function () {
            expect($this->response->getStatusCode())->toBe(200);
        });

        it('draws the page in the site layout', function () {
            expect($this->response->getContent())->toContain('[top:themes:]');
        });

        it('shows the latest month\'s themes', function () {
            expect($this->response->getContent())->toContain('cost of living');
        });

        it('leaves out older months', function () {
            expect($this->response->getContent())->not->toContain('old theme');
        });

        it('says when a house has none', function () {
            expect($this->response->getContent())->toContain('No themes yet.');
        });

        it('offers the parliaments to pick from', function () {
            expect($this->response->getContent())->toContain('aria-label="Show houses"');
        });

        it('links to one house\'s themes', function () {
            expect($this->response->getContent())->toContain('/themes?house=senate');
        });
    });

    describe('with one house picked', function () {
        beforeEach(function () {
            MemberPageStubs::visitor('', themes_page_spec_person(true)->user_id);
        });

        it('shows only that house', function () {
            expect(MemberPageStubs::get('/themes?house=senate')->getContent())->not->toContain('House of Representatives</h3>');
        });

        it('answers 404 for an unknown house', function () {
            expect(MemberPageStubs::get('/themes?house=lords')->getStatusCode())->toBe(404);
        });
    });
});
