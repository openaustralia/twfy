<?php

/**
 * @file
 * The admin users view.
 */

require_once __DIR__.'/../../../../bootstrap.php';
require_once __DIR__.'/../../../Support/ViewTestCase.php';

uses(ViewTestCase::class);

/**
 * What the view shows, for a Superuser with id 1 looking at themselves and one other user, or read-only.
 *
 * @param  array<string, mixed>  $overrides
 *                                           Data to change.
 */
function users_view_data(array $overrides = []): array
{
    $can_edit = $overrides['can_edit'] ?? true;

    return $overrides + [
        'role' => '',
        'filters' => [['All', '/admin/users.php', true], ['Moderator', '/admin/users.php?role=Moderator', false]],
        'domain_filters' => [['All', '/admin/users.php', true], ['Disposable', '/admin/users.php?domain=disposable', false]],
        'result' => null,
        'can_edit' => $can_edit,
        'users' => [
            ['id' => 1, 'name' => 'Bea <Spec>', 'url' => '/user/?u=1', 'email' => 'bea@example.test', 'domain' => '', 'role' => 'Superuser', 'is_you' => $can_edit, 'account' => '', 'actions' => []],
            ['id' => 2, 'name' => 'Max <Spec>', 'url' => '/user/?u=2', 'email' => 'max@example.test', 'domain' => 'Disposable, flagged as spam', 'role' => 'User', 'is_you' => false, 'account' => 'Unconfirmed', 'actions' => [['label' => 'Edit', 'icon' => 'pencil', 'title' => 'Edit Max <Spec>', 'url' => '/user/?u=2', 'danger' => false]]],
        ],
        'page' => 1,
        'pages' => 1,
        'previous_url' => null,
        'next_url' => null,
        'changes' => [],
    ];
}

describe('admin.users for a Superuser', function () {
    beforeEach(function () {
        $this->view = $this->view('admin.users', users_view_data());
    });

    it('shows what UserCheck found for a domain', function () {
        $this->view->assertSee('Disposable, flagged as spam');
    });

    it('links to each email domain filter', function () {
        $this->view->assertSee('href="/admin/users.php?domain=disposable"', false);
    });

    it('links to a form for each user', function () {
        $this->view->assertSee('href="/user/?u=2" data-dialog="Edit Max &lt;Spec&gt;"', false);
    });

    it('names each row menu', function () {
        $this->view->assertSee('aria-label="Actions for Max &lt;Spec&gt;"', false);
    });

    it('has no forms in the rows', function () {
        $this->view->assertDontSee('<form', false);
    });

    it('marks their own row', function () {
        $this->view->assertSee('(you)');
    });

    it('escapes names', function () {
        $this->view->assertSee('Max &lt;Spec&gt;', false);
    });

    it('shows an unconfirmed account', function () {
        $this->view->assertSee('Unconfirmed');
    });
});

describe('admin.users when read-only', function () {
    beforeEach(function () {
        $this->view = $this->view('admin.users', users_view_data(['can_edit' => false]));
    });

    it('offers no editing', function () {
        $this->view->assertDontSee('data-dialog', false);
    });

    it('shows a staff role as a pill', function () {
        $this->view->assertSee('bg-violet-100 text-violet-800', false);
    });

    it('leaves an ordinary role plain', function () {
        $this->view->assertSee('>User</td>', false);
    });

    it('says only a Superuser can change roles', function () {
        $this->view->assertSee('Only a Superuser can change roles.');
    });
});

describe('admin.users with a result', function () {
    it('confirms a change in teal', function () {
        $this->view('admin.users', users_view_data(['result' => ['text' => 'The details were saved.', 'good' => true]]))
            ->assertSee('bg-teal-100 text-teal-800">The details were saved.</output>', false);
    });

    it('warns of a refusal in rose', function () {
        $this->view('admin.users', users_view_data(['result' => ['text' => 'No.', 'good' => false]]))
            ->assertSee('bg-rose-100 text-rose-800', false);
    });
});

describe('admin.users with one page', function () {
    it('has no pager', function () {
        $this->view('admin.users', users_view_data())->assertDontSee('Pages of users');
    });
});

describe('admin.users in the middle of several pages', function () {
    beforeEach(function () {
        $this->view = $this->view('admin.users', users_view_data(['page' => 2, 'pages' => 3, 'previous_url' => '/admin/users.php', 'next_url' => '/admin/users.php?page=3']));
    });

    it('links back', function () {
        $this->view->assertSee('href="/admin/users.php">&larr; Previous</a>', false);
    });

    it('links on', function () {
        $this->view->assertSee('href="/admin/users.php?page=3">Next &rarr;</a>', false);
    });
});

describe('admin.users filters', function () {
    it('marks the current choice', function () {
        $this->view('admin.users', users_view_data())->assertSee('aria-current="page">All</li>', false);
    });

    it('links to the others', function () {
        $this->view('admin.users', users_view_data())->assertSee('href="/admin/users.php?role=Moderator">Moderator</a>', false);
    });
});

describe('admin.users with no users', function () {
    it('says there are none', function () {
        $this->view('admin.users', users_view_data(['users' => []]))->assertSee('There are no users.');
    });

    it('says none have the role when filtered', function () {
        $this->view('admin.users', users_view_data(['users' => [], 'role' => 'Moderator']))->assertSee('No users have this role.');
    });
});

describe('admin.users role changes', function () {
    it('says there are none', function () {
        $this->view('admin.users', users_view_data())->assertSee('No roles have been changed here yet.');
    });

    it('shows the roles either side', function () {
        $change = ['when' => '2026-11-23 01:02:03', 'user' => ['name' => 'Max', 'url' => '/user/?u=2'], 'from' => 'User', 'to' => 'Administrator', 'by' => null];

        $this->view('admin.users', users_view_data(['changes' => [$change]]))->assertSee('User &rarr;', false);
    });

    it('names an unknown user', function () {
        $change = ['when' => '2026-11-23 01:02:03', 'user' => null, 'from' => 'User', 'to' => 'Moderator', 'by' => null];

        $this->view('admin.users', users_view_data(['changes' => [$change]]))->assertSee('Unknown user');
    });
});
