<?php

/**
 * @file
 * The admin users page and role changes, from the controller to the HTML. Uses fictional people.
 */

require_once __DIR__ . '/../../../bootstrap.php';
require_once __DIR__ . '/../../Support/AdminControllerTestCase.php';
require_once __DIR__ . '/../../Support/UserCheckFixtures.php';

use OpenAustralia\TWFY\Admin\UsersController;
use OpenAustralia\TWFY\Models\User;
use OpenAustralia\TWFY\Models\UserRoleChange;
use OpenAustralia\TWFY\UserRoles;

uses(AdminControllerTestCase::class);

/**
 * Creates a fictional user with a role.
 */
function users_page_user(string $first, string $role): User {
    return User::create(['firstname' => $first, 'lastname' => '<Aaa-pagespec>', 'email' => strtolower($first) . '@example.test', 'status' => $role, 'password' => 'password-hash', 'confirmed' => 1]);
}

describe('UsersController::index()', function () {
    beforeEach(function () {
        $this->boss = users_page_user('Bea', 'Superuser');
        $this->member = users_page_user('Max', 'User');
        $this->signInAs('Superuser', $this->boss->user_id);
    });

    describe('for a Superuser', function () {
        beforeEach(function () {
            $this->html = $this->render(fn () => (new UsersController())->index());
        });

        it('draws the page around the list', function () {
            expect($this->html)->toStartWith('[page_start]');
        });

        it('gives another user a form', function () {
            expect($this->html)->toContain('<input type="hidden" name="user_id" value="' . $this->member->user_id . '">');
        });

        it('gives no form for their own row', function () {
            expect($this->html)->not->toContain('name="user_id" value="' . $this->boss->user_id . '"');
        });

        it('escapes names', function () {
            expect($this->html)->toContain('Max &lt;Aaa-pagespec&gt;');
        });

        it('sets the page key for the menu', function () {
            expect($GLOBALS['this_page'])->toBe('admin_users');
        });
    });

    describe('filtered to a role', function () {
        it('leaves out the other roles', function () {
            $_GET['role'] = 'Superuser';

            $html = $this->render(fn () => (new UsersController())->index());

            expect($html)->not->toContain('Max &lt;Aaa-pagespec&gt;');
        });
    });

    describe('after a change', function () {
        it('says so', function () {
            $_GET['result'] = UserRoles::CHANGED;

            $html = $this->render(fn () => (new UsersController())->index());

            expect($html)->toContain('The role was changed.');
        });
    });

    describe('with a role change on record', function () {
        it('lists it', function () {
            UserRoleChange::create(['user_id' => $this->member->user_id, 'changed_by' => $this->boss->user_id, 'from_role' => 'User', 'to_role' => 'Moderator']);

            $html = $this->render(fn () => (new UsersController())->index());

            expect($html)->toContain('Moderator');
        });
    });
});

describe('UsersController::update()', function () {
    beforeEach(function () {
        $this->boss = users_page_user('Bea', 'Superuser');
        $this->member = users_page_user('Max', 'User');
        $this->signInAs('Superuser', $this->boss->user_id);
    });

    describe('without a posted form', function () {
        it('does nothing', function () {
            expect((new UsersController())->update())->toBeNull();
        });
    });

    describe('with a posted form', function () {
        beforeEach(function () {
            $_SERVER['REQUEST_METHOD'] = 'POST';
            $_POST = ['token' => UserRoles::token($this->boss->user_id, 'password-hash'), 'user_id' => (string) $this->member->user_id, 'new_role' => 'Moderator'];
        });

        it('changes the role', function () {
            (new UsersController())->update();

            expect(User::find($this->member->user_id)->status)->toBe('Moderator');
        });

        it('goes back to the list with the result', function () {
            expect((new UsersController())->update())->toBe('/admin/users.php?result=changed');
        });

        it('keeps the role filter and page', function () {
            $_GET = ['role' => 'User', 'page' => '2'];

            expect((new UsersController())->update())->toBe('/admin/users.php?role=User&page=2&result=changed');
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
            $this->html = $this->render(fn () => (new UsersController())->index());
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
            $this->html = $this->render(fn () => (new UsersController())->index());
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
            $html = $this->render(fn () => (new UsersController())->index());
            expect($html)->toContain('max@example.test');
        });
    });

    describe('after a role change with a domain filter', function () {
        it('keeps the domain filter', function () {
            $_SERVER['REQUEST_METHOD'] = 'POST';
            $_POST = ['token' => UserRoles::token($this->boss->user_id, 'password-hash'), 'user_id' => (string) $this->member->user_id, 'new_role' => 'Moderator'];
            $_GET = ['role' => 'User', 'domain' => 'disposable'];
            expect((new UsersController())->update())->toBe('/admin/users.php?role=User&domain=disposable&result=changed');
        });
    });
});
