<?php

/**
 * @file
 * Which features are on, for the whole site and for a person. Uses fictional people.
 */

require_once __DIR__ . '/../bootstrap.php';

use Illuminate\Support\Facades\DB;
use OpenAustralia\TWFY\Features\UserFeatures;
use OpenAustralia\TWFY\Models\User;

uses(TransactionalTestCase::class);

const USER_FEATURES_FEATURE = 'state-parliaments';

beforeEach(function () {
    $this->person = User::create(['firstname' => 'Ada', 'lastname' => 'Featurespec', 'email' => 'ada.featurespec@example.test', 'status' => 'User', 'password' => 'a-hash']);
});

describe('UserFeatures::enabledFor()', function () {
    describe('with nothing switched on', function () {
        it('is off for a visitor', function () {
            expect(UserFeatures::enabledFor(null, USER_FEATURES_FEATURE))->toBeFalse();
        });

        it('is off for a person', function () {
            expect(UserFeatures::enabledFor($this->person, USER_FEATURES_FEATURE))->toBeFalse();
        });

        it('is off for a Superuser', function () {
            $this->person->update(['status' => 'Superuser']);

            expect(UserFeatures::enabledFor($this->person, USER_FEATURES_FEATURE))->toBeFalse();
        });

        it('saves nothing for the person who asked', function () {
            UserFeatures::enabledFor($this->person, USER_FEATURES_FEATURE);

            expect(DB::table('features')->count())->toBe(0);
        });
    });

    describe('with the site switched on', function () {
        beforeEach(function () {
            UserFeatures::setSite(USER_FEATURES_FEATURE, true);
        });

        it('is on for a visitor', function () {
            expect(UserFeatures::enabledFor(null, USER_FEATURES_FEATURE))->toBeTrue();
        });

        it('is on for a person', function () {
            expect(UserFeatures::enabledFor($this->person, USER_FEATURES_FEATURE))->toBeTrue();
        });

        it('is off for a person it was set off for', function () {
            UserFeatures::setOverride($this->person, USER_FEATURES_FEATURE, false);

            expect(UserFeatures::enabledFor($this->person, USER_FEATURES_FEATURE))->toBeFalse();
        });

        it('follows the site again when the setting is removed', function () {
            UserFeatures::setOverride($this->person, USER_FEATURES_FEATURE, false);
            UserFeatures::removeOverride($this->person, USER_FEATURES_FEATURE);

            expect(UserFeatures::enabledFor($this->person, USER_FEATURES_FEATURE))->toBeTrue();
        });
    });

    describe('with the site switched off', function () {
        it('is on for a person it was set on for', function () {
            UserFeatures::setOverride($this->person, USER_FEATURES_FEATURE, true);

            expect(UserFeatures::enabledFor($this->person, USER_FEATURES_FEATURE))->toBeTrue();
        });

        it('is still off for a visitor', function () {
            UserFeatures::setOverride($this->person, USER_FEATURES_FEATURE, true);

            expect(UserFeatures::enabledFor(null, USER_FEATURES_FEATURE))->toBeFalse();
        });
    });

    describe('with a feature that does not exist', function () {
        it('is off', function () {
            UserFeatures::setOverride($this->person, 'nothing-like-it', true);

            expect(UserFeatures::enabledFor($this->person, 'nothing-like-it'))->toBeFalse();
        });

        it('saves nothing', function () {
            UserFeatures::setOverride($this->person, 'nothing-like-it', true);

            expect(DB::table('features')->where('name', 'nothing-like-it')->count())->toBe(0);
        });
    });
});

describe('UserFeatures::setSite()', function () {
    describe('switching it off again', function () {
        it('turns it off', function () {
            UserFeatures::setSite(USER_FEATURES_FEATURE, true);
            UserFeatures::setSite(USER_FEATURES_FEATURE, false);

            expect(UserFeatures::siteEnabled(USER_FEATURES_FEATURE))->toBeFalse();
        });
    });
});

describe('UserFeatures::overrides()', function () {
    describe('with nobody given a setting', function () {
        it('lists no one', function () {
            UserFeatures::setSite(USER_FEATURES_FEATURE, true);

            expect(UserFeatures::overrides())->toBeEmpty();
        });
    });

    describe('with a person given a setting', function () {
        beforeEach(function () {
            UserFeatures::setOverride($this->person, USER_FEATURES_FEATURE, true);
            $this->overrides = UserFeatures::overrides();
        });

        it('lists them once', function () {
            expect($this->overrides)->toHaveCount(1);
        });

        it('says who', function () {
            expect($this->overrides->first()['user']->user_id)->toBe($this->person->user_id);
        });

        it('says what the setting is', function () {
            expect($this->overrides->first()['on'])->toBeTrue();
        });
    });

    describe('with a setting removed', function () {
        it('lists no one', function () {
            UserFeatures::setOverride($this->person, USER_FEATURES_FEATURE, true);
            UserFeatures::removeOverride($this->person, USER_FEATURES_FEATURE);

            expect(UserFeatures::overrides())->toBeEmpty();
        });
    });
});
