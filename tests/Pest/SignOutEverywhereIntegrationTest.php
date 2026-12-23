<?php

/**
 * @file
 * Signing a user out everywhere. Uses fictional users.
 */

require_once __DIR__ . '/../bootstrap.php';

use OpenAustralia\TWFY\Models\Session;
use OpenAustralia\TWFY\Models\User;

uses(TransactionalTestCase::class);

/**
 * A fictional user, with a "remember me" token.
 */
function sign_out_spec_user(string $name, string $status = 'User'): User {
    $user = User::create([
        'firstname' => $name,
        'lastname' => 'Signoutspec',
        'email' => strtolower($name) . '.signoutspec@example.test',
        'password' => password_hash('old-password', PASSWORD_DEFAULT),
        'status' => $status,
        'confirmed' => true,
    ]);
    $user->forceFill(['remember_token' => 'old-remember-token'])->save();

    return $user;
}

/**
 * A session row for a user. A session id is 40 letters and digits.
 */
function sign_out_spec_session(string $id, ?User $user): void {
    Session::create(['id' => str_pad($id, 40, '0'), 'user_id' => $user?->user_id, 'payload' => '', 'last_activity' => time()]);
}

beforeEach(function () {
    $this->ann = sign_out_spec_user('Ann');
    $this->bob = sign_out_spec_user('Bob');
    sign_out_spec_session('annone', $this->ann);
    sign_out_spec_session('anntwo', $this->ann);
    sign_out_spec_session('bobone', $this->bob);
    $this->savedUser = $GLOBALS['THEUSER'] ?? null;
});

afterEach(function () {
    $GLOBALS['THEUSER'] = $this->savedUser;
    laravel_spec_new_request();
});

describe('User::signOutEverywhere()', function () {
    it('deletes the user\'s sessions', function () {
        $this->ann->signOutEverywhere();

        expect(Session::where('user_id', $this->ann->user_id)->count())->toBe(0);
    });

    it('leaves other users\' sessions', function () {
        $this->ann->signOutEverywhere();

        expect(Session::where('user_id', $this->bob->user_id)->count())->toBe(1);
    });

    it('replaces the "remember me" token', function () {
        $this->ann->signOutEverywhere();

        expect($this->ann->fresh()->remember_token)->not->toBe('old-remember-token');
    });

    it('leaves other users\' "remember me" tokens', function () {
        $this->ann->signOutEverywhere();

        expect($this->bob->fresh()->remember_token)->toBe('old-remember-token');
    });

    describe('keeping one session', function () {
        it('leaves that one', function () {
            $this->ann->signOutEverywhere(str_pad('annone', 40, '0'));

            expect(Session::where('user_id', $this->ann->user_id)->pluck('id')->all())->toBe([str_pad('annone', 40, '0')]);
        });
    });
});
