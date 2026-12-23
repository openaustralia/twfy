<?php

/**
 * @file
 * What is left of the old /user/ pages: signing out, changing postcode, and the prompt to sign in. Uses fictional
 * people.
 */

require_once __DIR__ . '/../../../bootstrap.php';
require_once __DIR__ . '/../../Support/AccountRequests.php';
require_once __DIR__ . '/../../Support/MemberPageStubs.php';

use OpenAustralia\TWFY\Models\Session;
use OpenAustralia\TWFY\Models\User;

uses(TransactionalTestCase::class);

defined('WEBPATH') || define('WEBPATH', '/');

beforeEach(function () {
    MemberPageStubs::bind();
    $this->user = User::create([
        'firstname' => 'Robin',
        'lastname' => 'Userpages',
        'email' => 'robin.userpages@example.invalid',
        'password' => password_hash('correct-horse', PASSWORD_DEFAULT),
        'confirmed' => true,
    ]);
});

afterEach(function () {
    MemberPageStubs::restoreVisitor();
    laravel_spec_new_request();
});

describe('GET /user/logout/', function () {
    describe('when signed in', function () {
        beforeEach(function () {
            $this->session = AccountRequests::signIn($this->user);
            $this->response = AccountRequests::send('GET', '/user/logout/?ret=%2Fmps', [], $this->session);
        });

        it('ends the session', function () {
            expect(Session::query()->whereKey($this->session['id'])->exists())->toBeFalse();
        });

        it('goes back to the page', function () {
            expect($this->response->headers->get('Location'))->toEndWith('/mps');
        });
    });

    describe('with a ret on another site', function () {
        it('goes to the home page', function () {
            expect(AccountRequests::send('GET', '/user/logout/?ret=https%3A%2F%2Fexample.com%2F')->headers->get('Location'))->not->toContain('example.com');
        });
    });

    describe('at the old file', function () {
        it('redirects', function () {
            expect(AccountRequests::send('GET', '/user/logout/index.php')->getStatusCode())->toBe(302);
        });
    });
});

describe('GET /user/changepc/', function () {
    it('shows the postcode form', function () {
        expect(AccountRequests::send('GET', '/user/changepc/')->getContent())->toContain('name="pc"');
    });

    describe('with forget=t', function () {
        beforeEach(function () {
            $this->response = AccountRequests::send('GET', '/user/changepc/?forget=t');
        });

        it('clears the electorate cookie', function () {
            $cookie = collect($this->response->headers->getCookies())->first(fn ($cookie) => $cookie->getName() === CONSTITUENCY_COOKIE);
            expect($cookie?->isCleared())->toBeTrue();
        });

        it('shows the form again', function () {
            expect($this->response->headers->get('Location'))->toEndWith('/user/changepc/');
        });
    });
});

describe('GET /user/prompt/', function () {
    it('sends them to sign in', function () {
        expect(AccountRequests::send('GET', '/user/prompt/?g=hansard')->headers->get('Location'))->toContain('/user/login');
    });

    it('comes back to the term', function () {
        expect(urldecode(AccountRequests::send('GET', '/user/prompt/?g=hansard')->headers->get('Location')))->toContain('ret=/addterm/?g=hansard');
    });

    it('keeps a phrase of several words', function () {
        expect(AccountRequests::send('GET', '/user/prompt/?type=2&g=point+of+order')->headers->get('Location'))->toEndWith('ret=%2Faddterm%2F%3Fg%3Dpoint%2Bof%2Border');
    });

    describe('with a ret on another site', function () {
        it('comes back to the term instead', function () {
            expect(urldecode(AccountRequests::send('GET', '/user/prompt/?g=hansard&ret=%2F%2Fexample.com')->headers->get('Location')))->not->toContain('example.com');
        });
    });
});
