<?php

/**
 * @file
 * Page-level specs for /user/, which joins people. Someone's own details are at /account/, and another user's at
 * /admin/user.php. Uses fictional people. The page runs in another process against the
 * committed database, so the row is real and removed afterwards.
 */

require_once __DIR__ . '/../PageRenderingIntegrationTestCase.php';

use OpenAustralia\TWFY\Models\User;
use OpenAustralia\TWFY\UserRoles;

uses(PageRenderingIntegrationTestCase::class);

const USER_EDIT_PAGE = __DIR__ . '/../../www/docs/user/index.php';
const USER_EDIT_PAGE_LASTNAME = 'Usereditspec';

afterEach(function () {
    User::where('lastname', USER_EDIT_PAGE_LASTNAME)->delete();
});

describe('/user/ for someone\'s own details', function () {
    beforeEach(function () {
        $this->hash = password_hash('Old-passw0rd', PASSWORD_DEFAULT);
        $this->bea = User::create([
            'firstname' => 'Bea',
            'lastname' => USER_EDIT_PAGE_LASTNAME,
            'email' => 'bea.usereditspec@example.test',
            'status' => 'User',
            'password' => $this->hash,
        ]);
        $this->cookies = $this->signedInCookies($this->bea);
        $this->token = UserRoles::token($this->bea->user_id, $this->hash, 'user-edit');
        $this->form = [
            'submitted' => 'true',
            'firstname' => 'Bea',
            'lastname' => USER_EDIT_PAGE_LASTNAME,
            'em' => 'new.usereditspec@example.test',
            'password' => 'New-passw0rd',
            'password2' => 'New-passw0rd',
            'constituency' => '',
        ];
        $this->stored = fn (): User => User::findOrFail($this->bea->user_id);
    });

    describe('with a GET', function () {
        it('redirects to the account pages', function (string $pg) {
            expect($this->renderPage(USER_EDIT_PAGE, 'GET', ['pg' => $pg], [], $this->cookies)['status'])->toBe(301);
        })->with(['edit', 'editother', '']);

        it('shows no form', function (string $pg) {
            expect($this->renderPage(USER_EDIT_PAGE, 'GET', ['pg' => $pg], [], $this->cookies)['output'])->toBe('');
        })->with(['edit', 'editother', '']);
    });

    describe('with a POST of the old form, and their token', function () {
        it('redirects', function () {
            expect($this->renderPage(USER_EDIT_PAGE, 'POST', [], ['pg' => 'edit', 'token' => $this->token] + $this->form, $this->cookies)['status'])->toBe(301);
        });

        it('leaves the email alone', function () {
            $this->renderPage(USER_EDIT_PAGE, 'POST', [], ['pg' => 'edit', 'token' => $this->token] + $this->form, $this->cookies);

            expect(($this->stored)()->email)->toBe('bea.usereditspec@example.test');
        });

        it('leaves the password alone', function () {
            $this->renderPage(USER_EDIT_PAGE, 'POST', [], ['pg' => 'edit', 'token' => $this->token] + $this->form, $this->cookies);

            expect(($this->stored)()->password)->toBe($this->hash);
        });
    });
});

describe('/user/ for joining', function () {
    describe('a join POST with no token', function () {
        it('is not refused', function () {
            $post = ['pg' => 'join', 'submitted' => 'true', 'firstname' => 'Cam', 'lastname' => USER_EDIT_PAGE_LASTNAME];

            expect($this->renderPage(USER_EDIT_PAGE, 'POST', [], $post)['status'])->not->toBe(403);
        });

        it('creates no one', function () {
            $post = ['pg' => 'join', 'submitted' => 'true', 'firstname' => 'Cam', 'lastname' => USER_EDIT_PAGE_LASTNAME];
            $this->renderPage(USER_EDIT_PAGE, 'POST', [], $post);

            expect(User::where('firstname', 'Cam')->where('lastname', USER_EDIT_PAGE_LASTNAME)->count())->toBe(0);
        });
    });
});
