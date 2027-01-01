<?php

/**
 * @file
 * The link in the email to someone who has just joined. Uses fictional people.
 */

require_once __DIR__.'/../../../bootstrap.php';
require_once __DIR__.'/../../../../www/includes/utility.php';
require_once __DIR__.'/../../Support/AccountRequests.php';
require_once __DIR__.'/../../Support/MemberPageStubs.php';

use OpenAustralia\TWFY\EmailSuppressions;
use OpenAustralia\TWFY\Models\Session;
use OpenAustralia\TWFY\Models\User;

uses(TransactionalTestCase::class);

defined('WEBPATH') || define('WEBPATH', '/');
defined('CONTACTEMAIL') || define('CONTACTEMAIL', 'contact@example.invalid');

beforeEach(function () {
    MemberPageStubs::bind();
    $this->user = User::create([
        'firstname' => 'Fay',
        'lastname' => 'Confirmspec',
        'email' => 'fay.confirmspec@example.test',
        'password' => 'stored-hash',
        'registrationtoken' => 'ConfirmSpecToken1',
        'confirmed' => false,
        'deleted' => false,
    ]);
    $this->token = $this->user->user_id.'-ConfirmSpecToken1';
    $this->visitor = AccountRequests::visitor();
    $this->follow = fn (?string $token = null) => AccountRequests::send('GET', '/U/'.($token ?? $this->token), [], $this->visitor);
    $this->press = fn (?string $token = null, bool $withToken = true) => AccountRequests::send('POST', '/user/confirm/', ['t' => $token ?? $this->token], $this->visitor, $withToken);
    $this->signedIn = fn (): bool => Session::query()->where('user_id', $this->user->user_id)->exists();
});

afterEach(function () {
    MemberPageStubs::restoreVisitor();
    laravel_spec_new_request();
});

describe('GET /U/TOKEN', function () {
    it('asks first', function () {
        expect(($this->follow)()->getContent())->toContain('Confirm and log in');
    });

    it('confirms nothing', function () {
        ($this->follow)();
        expect($this->user->fresh()->confirmed)->toBeFalse();
    });

    it('signs nobody in', function () {
        ($this->follow)();
        expect(($this->signedIn)())->toBeFalse();
    });

    it('takes the older separator', function () {
        expect(($this->follow)($this->user->user_id.'::ConfirmSpecToken1')->getStatusCode())->toBe(200);
    });

    it('answers at the long address', function () {
        expect(AccountRequests::send('GET', '/user/confirm/?t='.$this->token)->getStatusCode())->toBe(200);
    });

    it('takes a token with a slash', function () {
        $this->user->update(['registrationtoken' => 'old/token']);
        expect(($this->follow)($this->user->user_id.'-old/token')->getStatusCode())->toBe(200);
    });

    describe('with a token that names nobody', function () {
        it('says the link fails', function (string $token) {
            expect(($this->follow)($token)->getStatusCode())->toBe(400);
        })->with(['no separator' => 'abc', 'no such user' => '999999999-ConfirmSpecToken1', 'no token' => '1-']);
    });

    describe('when already confirmed', function () {
        it('sends them to log in', function () {
            $this->user->update(['confirmed' => true]);
            expect(($this->follow)()->headers->get('Location'))->toEndWith('/user/login');
        });
    });
});

describe('GET /user/confirm/', function () {
    it('says the link fails', function () {
        expect(AccountRequests::send('GET', '/user/confirm/')->getStatusCode())->toBe(400);
    });
});

describe('POST /user/confirm/', function () {
    describe('with a good token', function () {
        beforeEach(fn () => $this->response = ($this->press)());

        it('confirms the address', function () {
            expect($this->user->fresh()->confirmed)->toBeTrue();
        });

        it('signs them in', function () {
            expect(($this->signedIn)())->toBeTrue();
        });

        it('replaces the session', function () {
            expect(Session::query()->whereKey($this->visitor['id'])->exists())->toBeFalse();
        });

        it('goes to their details', function () {
            expect($this->response->headers->get('Location'))->toEndWith('/account');
        });
    });

    // Confirmation tokens survive email changes, so following one is not fresh proof that the address receives mail.
    it('leaves a suppression in place', function () {
        EmailSuppressions::suppress($this->user->email, 'hard_bounce');
        ($this->press)();
        expect(EmailSuppressions::isSuppressed($this->user->email))->toBeTrue();
    });

    describe('when already confirmed', function () {
        it('signs nobody in', function () {
            $this->user->update(['confirmed' => true]);
            ($this->press)();
            expect(($this->signedIn)())->toBeFalse();
        });
    });

    describe('for a deleted user', function () {
        it('confirms nothing', function () {
            $this->user->update(['deleted' => true]);
            ($this->press)();
            expect($this->user->fresh()->confirmed)->toBeFalse();
        });
    });

    describe('with the wrong token', function () {
        it('signs nobody in', function (string $token) {
            ($this->press)($this->user->user_id.'-'.$token);
            expect(($this->signedIn)())->toBeFalse();
        })->with(['another token' => 'wrong', 'the wrong case' => 'confirmspectoken1']);
    });

    describe('without a CSRF token', function () {
        it('is refused', function () {
            expect(($this->press)(null, false)->getStatusCode())->toBe(419);
        });
    });
});
