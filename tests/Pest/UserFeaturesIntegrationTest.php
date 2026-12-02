<?php

/**
 * @file
 * Who can see a feature that is not ready for everyone. Uses fictional people.
 */

use Illuminate\Support\Facades\DB;
use OpenAustralia\TWFY\Features\UserFeatures;
use OpenAustralia\TWFY\Models\User;

const USER_FEATURES_FEATURE = 'state-parliaments';

/**
 * A person with a role.
 */
function user_features_person(string $role): User {
    return User::create([
        'firstname' => 'Ada',
        'lastname' => 'Featurespec',
        'email' => strtolower($role) . '.featurespec@example.test',
        'status' => $role,
        'password' => 'a-hash',
    ]);
}

afterEach(function () {
    $scopes = User::where('lastname', 'Featurespec')->pluck('user_id')->map(fn (int $id): string => User::class . '|' . $id);
    DB::table('features')->whereIn('scope', $scopes)->delete();
    User::where('lastname', 'Featurespec')->delete();
});

describe('UserFeatures::enabledFor()', function () {
    describe('without a user', function () {
        it('is off', function () {
            expect(UserFeatures::enabledFor(null, USER_FEATURES_FEATURE))->toBeFalse();
        });
    });

    describe('with an ordinary user', function () {
        it('is off', function () {
            expect(UserFeatures::enabledFor(user_features_person('User'), USER_FEATURES_FEATURE))->toBeFalse();
        });
    });

    describe('with an Administrator or Superuser it was not turned on for', function () {
        it('is off', function (string $role) {
            expect(UserFeatures::enabledFor(user_features_person($role), USER_FEATURES_FEATURE))->toBeFalse();
        })->with(['Administrator', 'Superuser']);
    });

    describe('when it was turned on for the user', function () {
        it('is on', function () {
            $person = user_features_person('User');
            UserFeatures::change($person, [USER_FEATURES_FEATURE => 'on']);

            expect(UserFeatures::enabledFor($person, USER_FEATURES_FEATURE))->toBeTrue();
        });
    });

    describe('with a feature that does not exist', function () {
        it('is off', function () {
            expect(UserFeatures::enabledFor(user_features_person('User'), 'nothing-like-it'))->toBeFalse();
        });
    });
});

describe('UserFeatures::change()', function () {
    describe('when the feature is not chosen', function () {
        it('turns it off', function () {
            $person = user_features_person('User');
            UserFeatures::change($person, [USER_FEATURES_FEATURE => 'on']);
            UserFeatures::change($person, []);

            expect(UserFeatures::grantedTo($person, USER_FEATURES_FEATURE))->toBeFalse();
        });
    });

    describe('with a value that is not on', function () {
        it('leaves it off', function () {
            $person = user_features_person('User');
            UserFeatures::change($person, [USER_FEATURES_FEATURE => 'yes']);

            expect(UserFeatures::grantedTo($person, USER_FEATURES_FEATURE))->toBeFalse();
        });
    });

    describe('with a feature that does not exist', function () {
        it('stores nothing', function () {
            UserFeatures::change(user_features_person('User'), ['nothing-like-it' => 'on']);

            expect(DB::table('features')->where('name', 'nothing-like-it')->count())->toBe(0);
        });
    });
});
