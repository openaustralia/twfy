<?php

/**
 * @file
 * The admin page of one user's details, from the controller to the HTML. Uses fictional people.
 */

require_once __DIR__.'/../../../bootstrap.php';
require_once __DIR__.'/../../Support/AdminControllerTestCase.php';
require_once __DIR__.'/../../Support/UrlStandIn.php';
require_once __DIR__.'/../../../../www/includes/utility.php';

use OpenAustralia\TWFY\Admin\UserEditController;
use OpenAustralia\TWFY\Models\Alert;
use OpenAustralia\TWFY\Models\Session;
use OpenAustralia\TWFY\Models\User;
use OpenAustralia\TWFY\Models\UserRoleChange;
use OpenAustralia\TWFY\UserRoles;

defined('CONTACTEMAIL') || define('CONTACTEMAIL', 'contact@example.test');

uses(AdminControllerTestCase::class);

/**
 * Creates a fictional user with a role, a "remember me" token and a session.
 */
function user_edit_spec_user(string $first, string $role): User
{
    $user = User::create(['firstname' => $first, 'lastname' => '<Usereditspec>', 'email' => strtolower($first).'.usereditspec@example.test', 'status' => $role, 'password' => 'password-hash', 'confirmed' => 1]);
    $user->forceFill(['remember_token' => 'old-remember-token'])->save();
    Session::create(['id' => str_pad(strtolower($first), 40, '0'), 'user_id' => $user->user_id, 'payload' => '', 'last_activity' => time()]);

    return $user;
}

beforeEach(function () {
    $this->boss = user_edit_spec_user('Bea', 'Superuser');
    $this->max = user_edit_spec_user('Max', 'User');
    $this->ari = user_edit_spec_user('Ari', 'User');
    $this->signInAs('Superuser', $this->boss->user_id);
    $this->tokenFor = fn (User $target): string => UserRoles::token($this->boss->user_id, 'password-hash', 'user-edit:'.$target->user_id);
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

        return (new UserEditController)->update();
    };
    $this->stored = fn (): User => $this->max->fresh();
});

describe('UserEditController::edit()', function () {
    describe('for a Superuser', function () {
        beforeEach(function () {
            $_GET['u'] = (string) $this->max->user_id;
            $this->html = $this->render(fn () => (new UserEditController)->edit());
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
            expect($this->html)->toContain('name="token" value="'.($this->tokenFor)($this->max).'"');
        });

        it('selects their role', function () {
            expect($this->html)->toContain('<option selected>User</option>');
        });

        it('has a save button', function () {
            expect($this->html)->toContain('>Save</button>');
        });

        it('has no password box', function () {
            expect($this->html)->not->toContain('type="password"');
        });
    });

    describe('for an admin who is not a Superuser', function () {
        beforeEach(function () {
            $this->signInAs('Moderator', $this->boss->user_id);
            $_GET['u'] = (string) $this->max->user_id;
            $this->html = $this->render(fn () => (new UserEditController)->edit());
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

    describe('for their own details', function () {
        it('offers no role', function () {
            $_GET['u'] = (string) $this->boss->user_id;

            expect($this->render(fn () => (new UserEditController)->edit()))->not->toContain('name="new_role"');
        });
    });

    describe('with an id that is not a user', function () {
        it('says so', function () {
            $_GET['u'] = '4x';

            expect($this->render(fn () => (new UserEditController)->edit()))->toContain('There is no user with that id.');
        });
    });

    describe('asked to confirm', function () {
        beforeEach(function () {
            $this->ask = function (User $user, string $do): string {
                $_GET = ['u' => (string) $user->user_id, 'do' => $do];

                return $this->render(fn () => (new UserEditController)->edit());
            };
        });

        it('asks before deleting', function () {
            expect(($this->ask)($this->max, 'delete'))->toContain('name="do" value="user-delete"');
        });

        it('asks before a password reset', function () {
            expect(($this->ask)($this->max, 'reset-password'))->toContain('name="do" value="password-reset"');
        });

        it('asks before restoring', function () {
            $this->max->update(['deleted' => true]);

            expect(($this->ask)($this->max->fresh(), 'restore'))->toContain('name="do" value="user-restore"');
        });

        it('deletes nobody by asking', function () {
            ($this->ask)($this->max, 'delete');

            expect(($this->stored)()->deleted)->toBeFalse();
        });

        it('never offers to delete themselves', function () {
            expect(($this->ask)($this->boss, 'delete'))->not->toContain('user-delete');
        });

        it('shows an Administrator the details', function () {
            $this->signInAs('Administrator', $this->boss->user_id);

            expect(($this->ask)($this->max, 'delete'))->toContain('<fieldset disabled');
        });
    });

    describe('after a save', function () {
        it('says so', function () {
            $_GET = ['u' => (string) $this->max->user_id, 'result' => 'saved'];

            expect($this->render(fn () => (new UserEditController)->edit()))->toContain('The details were saved.');
        });
    });

    describe('after a refused save', function () {
        beforeEach(function () {
            $controller = new UserEditController;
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

            expect((new UserEditController)->update())->toBeNull();
        });
    });

    describe('with a posted form', function () {
        it('goes back to the user with the result', function () {
            expect(($this->post)())->toBe('/admin/user.php?u='.$this->max->user_id.'&result=saved');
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

    describe('with a new role', function () {
        beforeEach(function () {
            ($this->post)(['new_role' => 'Moderator']);
        });

        it('saves it', function () {
            expect(($this->stored)()->status)->toBe('Moderator');
        });

        it('records who changed it', function () {
            expect(UserRoleChange::where('user_id', $this->max->user_id)->value('changed_by'))->toBe($this->boss->user_id);
        });
    });

    describe('with a role we do not have', function () {
        it('changes nothing', function () {
            ($this->post)(['new_role' => 'Overlord', 'firstname' => 'Maxine']);

            expect(($this->stored)()->only(['status', 'firstname']))->toBe(['status' => 'User', 'firstname' => 'Max']);
        });
    });

    describe('with a role for themselves', function () {
        it('keeps their own', function () {
            $_SERVER['REQUEST_METHOD'] = 'POST';
            $_GET = ['u' => (string) $this->boss->user_id];
            $_POST = ['token' => ($this->tokenFor)($this->boss), 'firstname' => 'Bea', 'lastname' => '', 'email' => 'bea.usereditspec@example.test', 'new_role' => 'User'];
            (new UserEditController)->update();

            expect($this->boss->fresh()->status)->toBe('Superuser');
        });
    });

    describe('from an admin who is not a Superuser', function () {
        it('changes no role', function () {
            $this->signInAs('Administrator', $this->boss->user_id);
            ($this->post)(['new_role' => 'Superuser']);

            expect(($this->stored)()->status)->toBe('User');
        });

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
            $_GET = ['u' => (string) $this->max->user_id.'.5'];
            $_POST = ['token' => ($this->tokenFor)($this->max), 'firstname' => 'Maxine'];

            expect((new UserEditController)->update())->toBeNull();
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
            ($this->post)(['email' => str_repeat('a', 250).'@example.test']);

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

    describe('with a password', function () {
        it('keeps the old one', function () {
            ($this->post)(['password' => 'New-passw0rd', 'password_confirmation' => 'New-passw0rd']);

            expect(($this->stored)()->password)->toBe('password-hash');
        });
    });

    describe('for a deleted user', function () {
        it('keeps them deleted', function () {
            $this->max->update(['deleted' => true]);
            ($this->post)(['firstname' => 'Maxine']);

            expect(($this->stored)()->only(['firstname', 'deleted']))->toBe(['firstname' => 'Maxine', 'deleted' => true]);
        });
    });
});

describe('UserEditController::update() for a reset', function () {
    beforeEach(function () {
        $this->sent = [];
        set_mail_transport(function (string $to, string $subject, string $message): bool {
            $this->sent[] = ['to' => $to, 'message' => $message];

            return true;
        });
        $this->reset = fn (?string $token = null): ?string => ($this->post)([
            'do' => 'password-reset',
            'token' => $token ?? UserRoles::token($this->boss->user_id, 'password-hash', 'password-reset:'.$this->max->user_id),
            'firstname' => 'Maxine',
        ]);
    });

    afterEach(function () {
        set_mail_transport(null);
    });

    it('emails only that user', function () {
        ($this->reset)();

        expect(array_column($this->sent, 'to'))->toBe(['max.usereditspec@example.test']);
    });

    it('emails a reset link', function () {
        ($this->reset)();

        expect($this->sent[0]['message'])->toContain('/user/password/reset/');
    });

    it('says it was sent', function () {
        expect(($this->reset)())->toEndWith('&result=reset-sent');
    });

    it('leaves the password alone', function () {
        ($this->reset)();

        expect(($this->stored)()->password)->toBe('password-hash');
    });

    it('leaves the details alone', function () {
        ($this->reset)();

        expect(($this->stored)()->firstname)->toBe('Max');
    });

    it('emails nobody for an Administrator', function () {
        $this->signInAs('Administrator', $this->boss->user_id);
        ($this->reset)();

        expect($this->sent)->toBe([]);
    });

    describe('sent twice in a minute', function () {
        it('asks them to wait', function () {
            ($this->reset)();

            expect(($this->reset)())->toEndWith('&result=reset-wait');
        });
    });

    describe('when the email fails to send', function () {
        beforeEach(function () {
            set_mail_transport(fn (): bool => false);
            $this->result = ($this->reset)();
        });

        it('says it was not sent', function () {
            expect($this->result)->toEndWith('&result=reset-failed');
        });

        it('can be tried again straight away', function () {
            set_mail_transport(fn (): bool => true);

            expect(($this->reset)())->toEndWith('&result=reset-sent');
        });
    });

    describe('with the token for saving details', function () {
        it('emails nobody', function () {
            ($this->reset)(($this->tokenFor)($this->max));

            expect($this->sent)->toBe([]);
        });
    });

    describe('for a deleted user', function () {
        it('says it was not sent', function () {
            $this->max->update(['deleted' => true]);

            expect(($this->reset)())->toEndWith('&result=reset-failed');
        });
    });
});

describe('UserEditController::update() for a delete', function () {
    beforeEach(function () {
        $this->delete = function (User $user, ?string $token = null): ?string {
            $_SERVER['REQUEST_METHOD'] = 'POST';
            $_GET = ['u' => (string) $user->user_id];
            $_POST = ['do' => 'user-delete', 'token' => $token ?? UserRoles::token($this->boss->user_id, 'password-hash', 'user-delete:'.$user->user_id)];

            return (new UserEditController)->update();
        };
    });

    it('marks the user deleted', function () {
        ($this->delete)($this->max);

        expect(($this->stored)()->deleted)->toBeTrue();
    });

    it('signs the user out everywhere', function () {
        ($this->delete)($this->max);

        expect(Session::where('user_id', $this->max->user_id)->count())->toBe(0);
    });

    it('says so', function () {
        expect(($this->delete)($this->max))->toEndWith('&result=deleted');
    });

    it('refuses for themselves', function () {
        ($this->delete)($this->boss);

        expect($this->boss->fresh()->deleted)->toBeFalse();
    });

    it('refuses an Administrator', function () {
        $this->signInAs('Administrator', $this->boss->user_id);
        ($this->delete)($this->max);

        expect(($this->stored)()->deleted)->toBeFalse();
    });

    it('refuses the token for saving details', function () {
        ($this->delete)($this->max, ($this->tokenFor)($this->max));

        expect(($this->stored)()->deleted)->toBeFalse();
    });
});

describe('UserEditController::update() for a restore', function () {
    beforeEach(function () {
        $this->max->update(['deleted' => true]);
        $this->restore = function (string $purpose = 'user-restore'): ?string {
            $_SERVER['REQUEST_METHOD'] = 'POST';
            $_GET = ['u' => (string) $this->max->user_id];
            $_POST = ['do' => 'user-restore', 'token' => UserRoles::token($this->boss->user_id, 'password-hash', $purpose.':'.$this->max->user_id)];

            return (new UserEditController)->update();
        };
    });

    it('brings the user back', function () {
        ($this->restore)();

        expect(($this->stored)()->deleted)->toBeFalse();
    });

    it('says so', function () {
        expect(($this->restore)())->toEndWith('&result=restored');
    });

    it('refuses an Administrator', function () {
        $this->signInAs('Administrator', $this->boss->user_id);
        ($this->restore)();

        expect(($this->stored)()->deleted)->toBeTrue();
    });

    it('refuses the token for deleting', function () {
        ($this->restore)('user-delete');

        expect(($this->stored)()->deleted)->toBeTrue();
    });
});
