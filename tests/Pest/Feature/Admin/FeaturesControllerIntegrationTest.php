<?php

/**
 * @file
 * The admin features page and its changes, from the controller to the HTML. Uses fictional people.
 */

require_once __DIR__ . '/../../../bootstrap.php';
require_once __DIR__ . '/../../Support/AdminControllerTestCase.php';

use OpenAustralia\TWFY\Admin\FeaturesController;
use OpenAustralia\TWFY\Features\UserFeatures;
use OpenAustralia\TWFY\Models\User;
use OpenAustralia\TWFY\UserRoles;

uses(AdminControllerTestCase::class);

const FEATURES_PAGE_FEATURE = 'state-parliaments';

beforeEach(function () {
    $this->boss = User::create(['firstname' => 'Bea', 'lastname' => '<Aaa-featurespec>', 'email' => 'bea@example.test', 'status' => 'Superuser', 'password' => 'password-hash', 'confirmed' => 1]);
    $this->max = User::create(['firstname' => 'Max', 'lastname' => '<Aaa-featurespec>', 'email' => 'max@example.test', 'status' => 'User', 'password' => 'password-hash', 'confirmed' => 1]);
    $this->signInAs('Superuser', $this->boss->user_id);
    $this->post = function (array $fields, ?string $token = null): ?string {
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_POST = $fields + ['feature' => FEATURES_PAGE_FEATURE, 'token' => $token ?? UserRoles::token($this->boss->user_id, 'password-hash', 'admin-features')];
        return (new FeaturesController())->update();
    };
});

describe('FeaturesController::index()', function () {
    describe('for a Superuser', function () {
        beforeEach(function () {
            $this->html = $this->render(fn () => (new FeaturesController())->index());
        });

        it('draws the page around the list', function () {
            expect($this->html)->toStartWith('[page_start]');
        });

        it('lists the feature', function () {
            expect($this->html)->toContain('State parliaments');
        });

        it('gives a form to add a person', function () {
            expect($this->html)->toContain('name="email"');
        });

        it('sets the page key for the menu', function () {
            expect($GLOBALS['this_page'])->toBe('admin_features');
        });

        it('does not list everybody', function () {
            expect($this->html)->not->toContain('max@example.test');
        });
    });

    describe('with a person given a setting', function () {
        beforeEach(function () {
            UserFeatures::setOverride($this->max, FEATURES_PAGE_FEATURE, true);
            $this->html = $this->render(fn () => (new FeaturesController())->index());
        });

        it('lists them', function () {
            expect($this->html)->toContain('max@example.test');
        });

        it('escapes their name', function () {
            expect($this->html)->toContain('Max &lt;Aaa-featurespec&gt;');
        });

        it('gives a button to remove it', function () {
            expect($this->html)->toContain('value="remove"');
        });
    });

    describe('for an Administrator', function () {
        it('gives no forms', function () {
            $this->signInAs('Administrator', $this->boss->user_id);

            expect($this->render(fn () => (new FeaturesController())->index()))->not->toContain('<form');
        });
    });

    describe('after a change', function () {
        it('says so', function () {
            $_GET['result'] = 'site';

            expect($this->render(fn () => (new FeaturesController())->index()))->toContain('The site&#039;s setting was saved.');
        });
    });
});

describe('FeaturesController::update()', function () {
    describe('without a posted form', function () {
        it('does nothing', function () {
            expect((new FeaturesController())->update())->toBeNull();
        });
    });

    describe('switching the site on', function () {
        it('turns it on', function () {
            ($this->post)(['action' => 'site', 'state' => 'on']);

            expect(UserFeatures::siteEnabled(FEATURES_PAGE_FEATURE))->toBeTrue();
        });

        it('goes back to the page with the result', function () {
            expect(($this->post)(['action' => 'site', 'state' => 'on']))->toBe('/admin/features.php?result=site');
        });
    });

    describe('switching the site off', function () {
        it('turns it off', function () {
            UserFeatures::setSite(FEATURES_PAGE_FEATURE, true);
            ($this->post)(['action' => 'site']);

            expect(UserFeatures::siteEnabled(FEATURES_PAGE_FEATURE))->toBeFalse();
        });
    });

    describe('giving a person a setting by email', function () {
        it('sets it', function () {
            ($this->post)(['action' => 'override', 'email' => ' max@example.test ', 'state' => 'on']);

            expect(UserFeatures::override($this->max, FEATURES_PAGE_FEATURE))->toBeTrue();
        });

        it('can set it off', function () {
            ($this->post)(['action' => 'override', 'email' => 'max@example.test', 'state' => 'off']);

            expect(UserFeatures::override($this->max, FEATURES_PAGE_FEATURE))->toBeFalse();
        });
    });

    describe('with an email nobody has', function () {
        it('says so', function () {
            expect(($this->post)(['action' => 'override', 'email' => 'nobody@example.test', 'state' => 'on']))->toBe('/admin/features.php?result=no_user');
        });
    });

    describe('removing a person\'s setting', function () {
        it('makes them follow the site', function () {
            UserFeatures::setOverride($this->max, FEATURES_PAGE_FEATURE, true);
            ($this->post)(['action' => 'remove', 'user_id' => (string) $this->max->user_id]);

            expect(UserFeatures::override($this->max, FEATURES_PAGE_FEATURE))->toBeNull();
        });
    });

    describe('with the wrong token', function () {
        it('changes nothing', function () {
            ($this->post)(['action' => 'site', 'state' => 'on'], 'wrong');

            expect(UserFeatures::siteEnabled(FEATURES_PAGE_FEATURE))->toBeFalse();
        });

        it('says the form expired', function () {
            expect(($this->post)(['action' => 'site', 'state' => 'on'], 'wrong'))->toBe('/admin/features.php?result=bad_token');
        });
    });

    describe('by an Administrator', function () {
        beforeEach(function () {
            $this->signInAs('Administrator', $this->boss->user_id);
        });

        it('changes nothing', function () {
            ($this->post)(['action' => 'site', 'state' => 'on']);

            expect(UserFeatures::siteEnabled(FEATURES_PAGE_FEATURE))->toBeFalse();
        });

        it('says only a Superuser can', function () {
            expect(($this->post)(['action' => 'site', 'state' => 'on']))->toBe('/admin/features.php?result=forbidden');
        });
    });

    describe('with a feature that does not exist', function () {
        it('changes nothing', function () {
            expect(($this->post)(['action' => 'site', 'state' => 'on', 'feature' => 'nothing-like-it']))->toBe('/admin/features.php?result=invalid');
        });
    });
});
