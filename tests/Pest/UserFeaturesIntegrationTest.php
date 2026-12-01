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
    it('is off for a visitor who is not signed in', function () {
        expect(UserFeatures::enabledFor(null, USER_FEATURES_FEATURE))->toBeFalse();
    });

    it('is off for an ordinary user', function () {
        expect(UserFeatures::enabledFor(user_features_person('User'), USER_FEATURES_FEATURE))->toBeFalse();
    });

    it('is on for an Administrator', function (string $role) {
        expect(UserFeatures::enabledFor(user_features_person($role), USER_FEATURES_FEATURE))->toBeTrue();
    })->with(['Administrator', 'Superuser']);

    it('is on for a user it was turned on for', function () {
        $person = user_features_person('User');
        UserFeatures::change($person, [USER_FEATURES_FEATURE => 'on']);

        expect(UserFeatures::enabledFor($person, USER_FEATURES_FEATURE))->toBeTrue();
    });

    it('is off for a feature that does not exist', function () {
        expect(UserFeatures::enabledFor(user_features_person('Administrator'), 'nothing-like-it'))->toBeFalse();
    });
});

describe('UserFeatures::change()', function () {
    it('turns a feature off when it is not chosen', function () {
        $person = user_features_person('User');
        UserFeatures::change($person, [USER_FEATURES_FEATURE => 'on']);
        UserFeatures::change($person, []);

        expect(UserFeatures::grantedTo($person, USER_FEATURES_FEATURE))->toBeFalse();
    });

    it('ignores a value that is not on', function () {
        $person = user_features_person('User');
        UserFeatures::change($person, [USER_FEATURES_FEATURE => 'yes']);

        expect(UserFeatures::grantedTo($person, USER_FEATURES_FEATURE))->toBeFalse();
    });

    it('ignores a feature that does not exist', function () {
        $person = user_features_person('User');
        UserFeatures::change($person, ['nothing-like-it' => 'on']);

        expect(DB::table('features')->where('name', 'nothing-like-it')->count())->toBe(0);
    });
});
