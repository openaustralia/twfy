<?php

/**
 * @file
 * The database keeps one account for each email address. Uses fictional users.
 */

require_once __DIR__ . '/../bootstrap.php';

use Illuminate\Database\UniqueConstraintViolationException;
use OpenAustralia\TWFY\Models\Alert;
use OpenAustralia\TWFY\Models\User;

uses(TransactionalTestCase::class);

/**
 * Makes an account with this address.
 */
function account_with(string $email): User {
    return User::create(['firstname' => 'Pat', 'lastname' => 'Uniquespec', 'email' => $email, 'password' => 'stored-hash']);
}

describe('users.email', function () {
    beforeEach(function () {
        $this->first = account_with('pat.uniquespec@example.test');
    });

    it('refuses a second account with the address', function () {
        expect(fn () => account_with('pat.uniquespec@example.test'))->toThrow(UniqueConstraintViolationException::class);
    });

    it('refuses it in other letters', function () {
        expect(fn () => account_with('PAT.uniquespec@example.test'))->toThrow(UniqueConstraintViolationException::class);
    });

    it('refuses it once the first account is deleted', function () {
        $this->first->update(['deleted' => true]);

        expect(fn () => account_with('pat.uniquespec@example.test'))->toThrow(UniqueConstraintViolationException::class);
    });

    it('refuses changing an account to a taken address', function () {
        $second = account_with('sam.uniquespec@example.test');

        expect(fn () => $second->update(['email' => 'pat.uniquespec@example.test']))->toThrow(UniqueConstraintViolationException::class);
    });

    it('allows a different address', function () {
        expect(account_with('sam.uniquespec@example.test')->exists)->toBeTrue();
    });
});

describe('USER::update_other_user()', function () {
    describe('with an address another account has', function () {
        beforeEach(function () {
            $this->savedUser = $GLOBALS['THEUSER'] ?? null;
            $this->savedPage = $GLOBALS['PAGE'] ?? null;
            // The legacy page object prints the error, which these specs don't need.
            $GLOBALS['PAGE'] = new class {

                /**
                 * Ignores the message.
                 */
                public function error_message(string $message): void {
                }

            };
            account_with('pat.uniquespec@example.test');
            $sam = account_with('sam.uniquespec@example.test');
            $this->alert = Alert::create(['email' => 'sam.uniquespec@example.test', 'criteria' => 'uniquespec', 'registrationtoken' => 'x', 'confirmed' => true]);
            $admin = User::create(['firstname' => 'Cat', 'lastname' => 'Uniquespec', 'email' => 'cat.uniquespec@example.test', 'password' => 'stored-hash', 'status' => 'Superuser']);
            twfy_laravel()->make('auth')->guard()->setUser($admin);
            $GLOBALS['THEUSER'] = new THEUSER();

            $this->result = $GLOBALS['THEUSER']->update_other_user(['user_id' => $sam->user_id, 'firstname' => 'Sam', 'lastname' => 'Uniquespec', 'email' => 'pat.uniquespec@example.test', 'constituency' => '', 'optin' => false]);
        });

        afterEach(function () {
            $GLOBALS['THEUSER'] = $this->savedUser;
            $GLOBALS['PAGE'] = $this->savedPage;
            laravel_spec_new_request();
        });

        it('fails', function () {
            expect($this->result)->toBeFalse();
        });

        it('leaves the alerts on the old address', function () {
            expect($this->alert->fresh()->email)->toBe('sam.uniquespec@example.test');
        });
    });
});
