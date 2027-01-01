<?php

/**
 * @file
 * Listing users and changing their roles. Uses fictional people.
 */

require_once __DIR__.'/../bootstrap.php';

use OpenAustralia\TWFY\Models\User;
use OpenAustralia\TWFY\Models\UserRoleChange;
use OpenAustralia\TWFY\UserRoles;

uses(TransactionalTestCase::class);

/**
 * Creates a fictional user with a role.
 */
function user_roles_spec_user(string $first, string $role): User
{
    return User::create(['firstname' => $first, 'lastname' => 'Aaa-rolespec', 'email' => strtolower($first).'@example.test', 'status' => $role, 'password' => 'hash-of-a-password']);
}

beforeEach(function () {
    $this->boss = user_roles_spec_user('Bea', 'Superuser');
    $this->admin = user_roles_spec_user('Ari', 'Administrator');
    $this->member = user_roles_spec_user('Max', 'User');
    $this->change = fn (User $user, string $role) => UserRoles::change($user, $role, $this->boss->user_id);
});

describe('UserRoles::change()', function () {
    it('changes the role', function () {
        ($this->change)($this->member, 'Administrator');

        expect(User::find($this->member->user_id)->status)->toBe('Administrator');
    });

    it('records who changed what', function () {
        ($this->change)($this->member, 'Moderator');

        expect(UserRoleChange::where('user_id', $this->member->user_id)->first()->only(['changed_by', 'from_role', 'to_role']))
            ->toBe(['changed_by' => $this->boss->user_id, 'from_role' => 'User', 'to_role' => 'Moderator']);
    });

    it('can revoke a role', function () {
        ($this->change)($this->admin, 'User');

        expect(User::find($this->admin->user_id)->status)->toBe('User');
    });

    describe('with the role it already has', function () {
        it('records nothing', function () {
            ($this->change)($this->member, 'User');

            expect(UserRoleChange::where('user_id', $this->member->user_id)->count())->toBe(0);
        });
    });
});

describe('UserRoles::token()', function () {
    it('differs between users', function () {
        expect(UserRoles::token(1, 'same-hash', 'one-form'))->not->toBe(UserRoles::token(2, 'same-hash', 'one-form'));
    });

    it('changes with the password', function () {
        expect(UserRoles::token(1, 'old-hash', 'one-form'))->not->toBe(UserRoles::token(1, 'new-hash', 'one-form'));
    });

    it('differs between purposes', function () {
        expect(UserRoles::token(1, 'same-hash', 'user-edit'))->not->toBe(UserRoles::token(1, 'same-hash', 'one-form'));
    });
});

describe('UserRoles::page()', function () {
    it('orders users by name', function () {
        $names = UserRoles::page(1)->where('lastname', 'Aaa-rolespec')->pluck('firstname')->all();

        expect($names)->toBe(['Ari', 'Bea', 'Max']);
    });

    it('leaves out password hashes', function () {
        expect(UserRoles::page(1)->first()->getAttributes())->not->toHaveKey('password');
    });
});

describe('UserRoles::page() for one role', function () {
    it('lists only that role', function () {
        expect(UserRoles::page(1, 'Superuser')->pluck('status')->unique()->all())->toBe(['Superuser']);
    });

    describe('with an unknown role', function () {
        it('lists everyone', function () {
            expect(UserRoles::page(1, 'Overlord')->count())->toBe(UserRoles::page(1)->count());
        });
    });
});

describe('UserRoles::pages()', function () {
    it('counts pages of 100', function () {
        expect(UserRoles::pages())->toBe(max(1, (int) ceil(User::count() / 100)));
    });
});

describe('UserRoles::recentChanges()', function () {
    beforeEach(function () {
        ($this->change)($this->member, 'Moderator');
        ($this->change)($this->member, 'Administrator');
        $this->latest = UserRoles::recentChanges()->first();
    });

    it('puts the newest first', function () {
        expect($this->latest->to_role)->toBe('Administrator');
    });

    it('loads who made it', function () {
        expect($this->latest->changedBy->firstname)->toBe('Bea');
    });
});
