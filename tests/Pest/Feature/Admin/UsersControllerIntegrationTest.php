<?php

/**
 * @file
 * The admin users page, from the controller to the HTML. Uses fictional people.
 */

require_once __DIR__.'/../../../bootstrap.php';
require_once __DIR__.'/../../Support/AdminControllerTestCase.php';
require_once __DIR__.'/../../Support/UrlStandIn.php';
require_once __DIR__.'/../../../../www/includes/utility.php';
require_once __DIR__.'/../../Support/UserCheckFixtures.php';

use OpenAustralia\TWFY\Admin\UsersController;
use OpenAustralia\TWFY\Models\User;
use OpenAustralia\TWFY\Models\UserRoleChange;

uses(AdminControllerTestCase::class);

/**
 * Creates a fictional user with a role.
 */
function users_page_user(string $first, string $role): User
{
    return User::create(['firstname' => $first, 'lastname' => '<Aaa-pagespec>', 'email' => strtolower($first).'@example.test', 'status' => $role, 'password' => 'password-hash', 'confirmed' => 1]);
}

describe('UsersController::index()', function () {
    beforeEach(function () {
        $this->boss = users_page_user('Bea', 'Superuser');
        $this->member = users_page_user('Max', 'User');
        $this->signInAs('Superuser', $this->boss->user_id);
    });

    describe('for a Superuser', function () {
        beforeEach(function () {
            $this->html = $this->render(fn () => (new UsersController)->index());
        });

        it('draws the page around the list', function () {
            expect($this->html)->toStartWith('[page_start]');
        });

        it('links to each user\'s form', function () {
            expect($this->html)->toContain('href="/admin/user.php?u='.$this->member->user_id.'" data-dialog=');
        });

        it('offers to delete another user', function () {
            expect($this->html)->toContain('u='.$this->member->user_id.'&amp;do=delete"');
        });

        it('never offers to delete themselves', function () {
            expect($this->html)->not->toContain('u='.$this->boss->user_id.'&amp;do=delete"');
        });

        it('escapes names', function () {
            expect($this->html)->toContain('Max &lt;Aaa-pagespec&gt;');
        });

        it('sets the page key for the menu', function () {
            expect($GLOBALS['this_page'])->toBe('admin_users');
        });
    });

    describe('with a deleted user', function () {
        beforeEach(function () {
            $this->member->update(['deleted' => true]);
            $this->html = $this->render(fn () => (new UsersController)->index());
        });

        it('offers no password reset', function () {
            expect($this->html)->not->toContain('u='.$this->member->user_id.'&amp;do=reset-password"');
        });

        it('offers to restore them', function () {
            expect($this->html)->toContain('u='.$this->member->user_id.'&amp;do=restore"');
        });

        it('still offers editing', function () {
            expect($this->html)->toContain('u='.$this->member->user_id.'" data-dialog=');
        });
    });

    describe('filtered to a role', function () {
        it('leaves out the other roles', function () {
            $_GET['role'] = 'Superuser';

            $html = $this->render(fn () => (new UsersController)->index());

            expect($html)->not->toContain('Max &lt;Aaa-pagespec&gt;');
        });
    });

    describe('after a change', function () {
        it('says so', function () {
            $_GET['result'] = 'saved';

            $html = $this->render(fn () => (new UsersController)->index());

            expect($html)->toContain('The details were saved.');
        });
    });

    describe('with a role change on record', function () {
        it('lists it', function () {
            UserRoleChange::create(['user_id' => $this->member->user_id, 'changed_by' => $this->boss->user_id, 'from_role' => 'User', 'to_role' => 'Moderator']);

            $html = $this->render(fn () => (new UsersController)->index());

            expect($html)->toContain('Moderator');
        });
    });
});

describe('UsersController::index() with email domain checks', function () {
    beforeEach(function () {
        $this->boss = users_page_user('Bea', 'Superuser');
        $this->member = users_page_user('Max', 'User');
        $this->temporary = User::create(['firstname' => 'Dee', 'lastname' => '<Aaa-pagespec>', 'email' => 'dee@throwaway.test', 'status' => 'User', 'password' => 'password-hash', 'confirmed' => 1]);
        UserCheckFixtures::row('throwaway.test', disposable: true);
        UserCheckFixtures::row('example.test');
        $this->signInAs('Superuser', $this->boss->user_id);
    });

    describe('without a domain filter', function () {
        beforeEach(function () {
            $this->html = $this->render(fn () => (new UsersController)->index());
        });

        it('lists every user', function () {
            expect($this->html)->toContain('dee@throwaway.test')->toContain('max@example.test');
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
            $this->html = $this->render(fn () => (new UsersController)->index());
        });

        it('lists the user at a disposable domain', function () {
            expect($this->html)->toContain('dee@throwaway.test');
        });

        it('leaves out the others', function () {
            expect($this->html)->not->toContain('max@example.test');
        });
    });

    describe('filtered to a domain filter we do not have', function () {
        it('lists every user', function () {
            $_GET['domain'] = 'bogus';
            $html = $this->render(fn () => (new UsersController)->index());
            expect($html)->toContain('max@example.test');
        });
    });
});
