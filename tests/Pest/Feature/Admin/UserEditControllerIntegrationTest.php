<?php

/**
 * @file
 * The admin page of one user's details, from the controller to the HTML. Uses fictional people.
 */

require_once __DIR__ . '/../../../bootstrap.php';
require_once __DIR__ . '/../../Support/AdminControllerTestCase.php';
require_once __DIR__ . '/../../../../www/includes/utility.php';

use OpenAustralia\TWFY\Admin\UserEditController;
use OpenAustralia\TWFY\Models\Alert;
use OpenAustralia\TWFY\Models\Session;
use OpenAustralia\TWFY\Models\User;
use OpenAustralia\TWFY\UserRoles;

uses(AdminControllerTestCase::class);

/**
 * Creates a fictional user with a role, a "remember me" token and a session.
 */
function user_edit_spec_user(string $first, string $role): User {
    $user = User::create(['firstname' => $first, 'lastname' => '<Usereditspec>', 'email' => strtolower($first) . '.usereditspec@example.test', 'status' => $role, 'password' => 'password-hash', 'confirmed' => 1]);
    $user->forceFill(['remember_token' => 'old-remember-token'])->save();
    Session::create(['id' => str_pad(strtolower($first), 40, '0'), 'user_id' => $user->user_id, 'payload' => '', 'last_activity' => time()]);
    return $user;
}

beforeEach(function () {
    $this->boss = user_edit_spec_user('Bea', 'Superuser');
    $this->max = user_edit_spec_user('Max', 'User');
    $this->ari = user_edit_spec_user('Ari', 'User');
    $this->signInAs('Superuser', $this->boss->user_id);
    $this->tokenFor = fn (User $target): string => UserRoles::token($this->boss->user_id, 'password-hash', 'user-edit:' . $target->user_id);
    $this->post = function (array $changes = [], ?string $token = null): ?string {
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_GET = ['u' => (string) $this->max->user_id];
        $_POST = $changes + [
            'token' => $token ?? ($this->tokenFor)($this->max),
            'firstname' => 'Max',
            'lastname' => '<Usereditspec>',
            'email' => 'max.usereditspec@example.test',
            'confirmed' => 'on',
        ];
        return (new UserEditController())->update();
    };
    $this->stored = fn (): User => $this->max->fresh();
});

describe('UserEditController::edit()', function () {
    describe('for a Superuser', function () {
        beforeEach(function () {
            $_GET['u'] = (string) $this->max->user_id;
            $this->html = $this->render(fn () => (new UserEditController())->edit());
        });

        it('draws the page around the form', function () {
            expect($this->html)->toStartWith('[page_start]');
        });

        it('sets the page key for the menu', function () {
            expect($GLOBALS['this_page'])->toBe('admin_user');
        });

        it('escapes names', function () {
            expect($this->html)->toContain('value="&lt;Usereditspec&gt;"');
        });

        it('carries the token for this user', function () {
            expect($this->html)->toContain('name="token" value="' . ($this->tokenFor)($this->max) . '"');
        });

        it('has a save button', function () {
            expect($this->html)->toContain('>Save</button>');
        });
    });

    describe('for an admin who is not a Superuser', function () {
        beforeEach(function () {
            $this->signInAs('Moderator', $this->boss->user_id);
            $_GET['u'] = (string) $this->max->user_id;
            $this->html = $this->render(fn () => (new UserEditController())->edit());
        });

        it('disables the form', function () {
            expect($this->html)->toContain('<fieldset disabled');
        });

        it('has no save button', function () {
            expect($this->html)->not->toContain('>Save</button>');
        });

        it('carries no token', function () {
            expect($this->html)->toContain('name="token" value=""');
        });
    });

    describe('with an id that is not a user', function () {
        it('says so', function () {
            $_GET['u'] = '4x';

            expect($this->render(fn () => (new UserEditController())->edit()))->toContain('There is no user with that id.');
        });
    });

    describe('after a save', function () {
        it('says so', function () {
            $_GET = ['u' => (string) $this->max->user_id, 'result' => 'saved'];

            expect($this->render(fn () => (new UserEditController())->edit()))->toContain('The details were saved.');
        });
    });

    describe('after a refused save', function () {
        beforeEach(function () {
            $controller = new UserEditController();
            $_SERVER['REQUEST_METHOD'] = 'POST';
            $_GET = ['u' => (string) $this->max->user_id];
            $_POST = ['token' => ($this->tokenFor)($this->max), 'firstname' => 'Maxine', 'lastname' => '', 'email' => 'not an address'];
            $controller->update();
            $this->html = $this->render(fn () => $controller->edit());
        });

        it('shows the error at the field', function () {
            expect($this->html)->toContain('Please enter a valid email address');
        });

        it('keeps what was typed', function () {
            expect($this->html)->toContain('value="Maxine"');
        });
    });
});

describe('UserEditController::update()', function () {
    describe('without a posted form', function () {
        it('does nothing', function () {
            $_GET['u'] = (string) $this->max->user_id;

            expect((new UserEditController())->update())->toBeNull();
        });
    });

    describe('with a posted form', function () {
        it('goes back to the user with the result', function () {
            expect(($this->post)())->toBe('/admin/user.php?u=' . $this->max->user_id . '&result=saved');
        });

        it('saves the name', function () {
            ($this->post)(['firstname' => 'Maxine']);

            expect(($this->stored)()->firstname)->toBe('Maxine');
        });

        it('saves an unticked box', function () {
            ($this->post)(['confirmed' => '']);

            expect(($this->stored)()->confirmed)->toBeFalsy();
        });

        it('leaves the role alone', function () {
            ($this->post)(['status' => 'Superuser']);

            expect(($this->stored)()->status)->toBe('User');
        });

        it('leaves the password alone', function () {
            ($this->post)();

            expect(($this->stored)()->password)->toBe('password-hash');
        });

        it('leaves the sessions alone', function () {
            ($this->post)();

            expect(Session::where('user_id', $this->max->user_id)->count())->toBe(1);
        });
    });

    describe('from an admin who is not a Superuser', function () {
        it('changes nothing', function () {
            $this->signInAs('Moderator', $this->boss->user_id);
            ($this->post)(['firstname' => 'Maxine']);

            expect(($this->stored)()->firstname)->toBe('Max');
        });
    });

    describe('with a token for another user', function () {
        it('changes nothing', function () {
            ($this->post)(['firstname' => 'Maxine'], ($this->tokenFor)($this->ari));

            expect(($this->stored)()->firstname)->toBe('Max');
        });
    });

    describe('without a token', function () {
        it('changes nothing', function () {
            ($this->post)(['firstname' => 'Maxine'], '');

            expect(($this->stored)()->firstname)->toBe('Max');
        });
    });

    describe('with an id that is not a whole number', function () {
        it('does nothing', function () {
            $_SERVER['REQUEST_METHOD'] = 'POST';
            $_GET = ['u' => (string) $this->max->user_id . '.5'];
            $_POST = ['token' => ($this->tokenFor)($this->max), 'firstname' => 'Maxine'];

            expect((new UserEditController())->update())->toBeNull();
        });
    });

    describe('with no name', function () {
        it('changes nothing', function () {
            ($this->post)(['firstname' => '', 'lastname' => '', 'email' => 'maxine.usereditspec@example.test']);

            expect(($this->stored)()->email)->toBe('max.usereditspec@example.test');
        });
    });

    describe('with a name over 255 characters', function () {
        it('keeps the old one', function () {
            ($this->post)(['firstname' => str_repeat('a', 256)]);

            expect(($this->stored)()->firstname)->toBe('Max');
        });
    });

    describe('with an email address over 255 characters', function () {
        it('keeps the old one', function () {
            ($this->post)(['email' => str_repeat('a', 250) . '@example.test']);

            expect(($this->stored)()->email)->toBe('max.usereditspec@example.test');
        });
    });

    describe('with an email address another user has', function () {
        it('keeps the old one', function () {
            ($this->post)(['email' => 'ari.usereditspec@example.test']);

            expect(($this->stored)()->email)->toBe('max.usereditspec@example.test');
        });
    });

    describe('with a new email address', function () {
        beforeEach(function () {
            $this->maxAlert = Alert::create(['email' => 'max.usereditspec@example.test', 'criteria' => 'usereditspec', 'registrationtoken' => 'x', 'confirmed' => true]);
            $this->bossAlert = Alert::create(['email' => 'bea.usereditspec@example.test', 'criteria' => 'usereditspec', 'registrationtoken' => 'x', 'confirmed' => true]);
            $this->max->update(['pending_email' => 'waiting.usereditspec@example.test']);
            ($this->post)(['email' => 'maxine.usereditspec@example.test']);
        });

        it('saves it', function () {
            expect(($this->stored)()->email)->toBe('maxine.usereditspec@example.test');
        });

        it('cancels a change waiting for the old one', function () {
            expect(($this->stored)()->pending_email)->toBeNull();
        });

        it('moves the user\'s alerts', function () {
            expect($this->maxAlert->fresh()->email)->toBe('maxine.usereditspec@example.test');
        });

        it('leaves the admin\'s alerts alone', function () {
            expect($this->bossAlert->fresh()->email)->toBe('bea.usereditspec@example.test');
        });
    });

    describe('with a new password', function () {
        beforeEach(function () {
            ($this->post)(['password' => 'New-passw0rd', 'password_confirmation' => 'New-passw0rd']);
        });

        it('saves it', function () {
            expect(password_verify('New-passw0rd', ($this->stored)()->password))->toBeTrue();
        });

        it('signs the user out everywhere', function () {
            expect(Session::where('user_id', $this->max->user_id)->count())->toBe(0);
        });

        it('replaces the "remember me" token', function () {
            expect(($this->stored)()->remember_token)->not->toBe('old-remember-token');
        });

        it('leaves other users signed in', function () {
            expect(Session::where('user_id', $this->ari->user_id)->count())->toBe(1);
        });
    });

    describe('with passwords that differ', function () {
        it('keeps the old password', function () {
            ($this->post)(['password' => 'New-passw0rd', 'password_confirmation' => 'Other-passw0rd']);

            expect(($this->stored)()->password)->toBe('password-hash');
        });
    });

    describe('with the deleted box ticked', function () {
        beforeEach(function () {
            ($this->post)(['deleted' => 'on']);
        });

        it('marks the user deleted', function () {
            expect(($this->stored)()->deleted)->toBeTruthy();
        });

        it('signs the user out everywhere', function () {
            expect(Session::where('user_id', $this->max->user_id)->count())->toBe(0);
        });
    });

    describe('for the Superuser\'s own password', function () {
        it('keeps the session it was changed in', function () {
            twfy_laravel_session()->setId(str_pad('bea', 40, '0'));
            Session::create(['id' => str_pad('beatwo', 40, '0'), 'user_id' => $this->boss->user_id, 'payload' => '', 'last_activity' => time()]);
            $_SERVER['REQUEST_METHOD'] = 'POST';
            $_GET = ['u' => (string) $this->boss->user_id];
            $_POST = ['token' => ($this->tokenFor)($this->boss), 'firstname' => 'Bea', 'lastname' => '', 'email' => 'bea.usereditspec@example.test', 'password' => 'New-passw0rd', 'password_confirmation' => 'New-passw0rd'];
            (new UserEditController())->update();

            expect(Session::where('user_id', $this->boss->user_id)->pluck('id')->all())->toBe([str_pad('bea', 40, '0')]);
        });
    });
});
