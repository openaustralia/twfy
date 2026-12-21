<?php

/**
 * @file
 * The admin alert pages, from the controller to the HTML. Uses fictional alerts.
 */

require_once __DIR__ . '/../../../bootstrap.php';
require_once __DIR__ . '/../../Support/AdminControllerTestCase.php';
require_once __DIR__ . '/../../Support/AlertFixtures.php';
require_once __DIR__ . '/../../Support/UserCheckFixtures.php';
require_once __DIR__ . '/../../../../www/includes/easyparliament/searchengine.php';

use OpenAustralia\TWFY\Admin\AlertsController;

uses(AdminControllerTestCase::class);

describe('AlertsController::index()', function () {
    beforeEach(function () {
        AlertFixtures::alert('visitor@example.invalid', '"><script>alert(1)</script>');
        AlertFixtures::alert('gone@example.invalid', 'budget', true, true);
        $this->html = $this->render(fn () => (new AlertsController())->index());
    });

    it('draws no script tag', function () {
        expect($this->html)->not->toContain('<script>');
    });

    it('lists an active alert', function () {
        expect($this->html)->toContain('visitor@example.invalid');
    });

    it('lists a deleted alert', function () {
        expect($this->html)->toContain('gone@example.invalid');
    });

    it('sets the page key for the menu', function () {
        expect($GLOBALS['this_page'])->toBe('admin_alerts');
    });
});

describe('AlertsController::index() with email domain checks', function () {
    beforeEach(function () {
        AlertFixtures::alert('temp@throwaway.test', 'budget');
        AlertFixtures::alert('person@example.invalid', 'tax');
        UserCheckFixtures::row('throwaway.test', disposable: true);
        UserCheckFixtures::row('example.invalid');
    });

    describe('without a domain filter', function () {
        beforeEach(function () {
            $this->html = $this->render(fn () => (new AlertsController())->index());
        });

        it('lists every alert', function () {
            expect($this->html)->toContain('temp@throwaway.test')->toContain('person@example.invalid');
        });

        it('labels a disposable domain', function () {
            expect($this->html)->toContain('Disposable');
        });

        it('links to each filter', function () {
            expect($this->html)->toContain('domain=disposable')->toContain('domain=unchecked');
        });
    });

    describe('filtered to disposable domains', function () {
        beforeEach(function () {
            $_GET['domain'] = 'disposable';
            $this->html = $this->render(fn () => (new AlertsController())->index());
        });

        it('lists the alert at a disposable domain', function () {
            expect($this->html)->toContain('temp@throwaway.test');
        });

        it('leaves out the others', function () {
            expect($this->html)->not->toContain('person@example.invalid');
        });
    });
});

describe('AlertsController::stats()', function () {
    beforeEach(function () {
        AlertFixtures::member(10001);
        AlertFixtures::alert('a@example.invalid', 'budget,tax');
        AlertFixtures::alert('b@example.invalid', 'speaker:10001');
        $this->html = $this->render(fn () => (new AlertsController())->stats());
    });

    it('names a followed person', function () {
        expect($this->html)->toContain('Alex Example');
    });

    it('lists criteria that look like separate sign-ups', function () {
        expect($this->html)->toContain('budget,tax');
    });

    it('sets the page key for the menu', function () {
        expect($GLOBALS['this_page'])->toBe('alert_stats');
    });
});
