<?php

namespace OpenAustralia\TWFY\Admin;

use OpenAustralia\TWFY\EmailDomains\DomainFilter;
use OpenAustralia\TWFY\Models\User;
use OpenAustralia\TWFY\Models\UserRoleChange;
use OpenAustralia\TWFY\UserRoles;

/**
 * The admin list of users and their roles. A Superuser edits one in a dialog, with the form from UserEditController.
 */
class UsersController extends AdminController
{
    /**
     * The users on one page, filtered to a role, and the latest role changes.
     */
    public function index(): void
    {
        $this->page('admin_users', function () {
            global $THEUSER;

            $role = self::role();
            $domain = self::domain();
            $page = self::pageNumber();
            $pages = UserRoles::pages($role, $domain);
            $superuser = $THEUSER->isloggedin() && $THEUSER->status() === 'Superuser';
            $editor_id = $superuser ? (int) $THEUSER->user_id() : null;

            $listed = UserRoles::page($page, $role, $domain);
            $domains = DomainFilter::labels($listed->pluck('email'));

            $users = $listed->map(fn (User $user): array => [
                'id' => $user->user_id,
                'name' => $user->fullName(),
                'url' => $this->userUrl($user->user_id),
                'email' => $user->email,
                'domain' => $domains[strtolower($user->email)],
                'role' => (string) $user->status,
                'is_you' => $user->user_id === $editor_id,
                'account' => $user->deleted ? 'Deleted' : ($user->confirmed ? '' : 'Unconfirmed'),
                'actions' => $this->actions($user, $user->user_id === $editor_id),
            ])->all();

            $changes = UserRoles::recentChanges()->map(fn (UserRoleChange $change): array => [
                'when' => (string) $change->created_at,
                'user' => $change->user === null ? null : ['name' => $change->user->fullName(), 'url' => $this->userUrl($change->user->user_id)],
                'from' => $change->from_role,
                'to' => $change->to_role,
                'by' => $change->changedBy === null ? null : ['name' => $change->changedBy->fullName(), 'url' => $this->userUrl($change->changedBy->user_id)],
            ])->all();

            return $this->view('admin.users', [
                'role' => $role,
                'filters' => $this->filters($role),
                'domain_filters' => $this->domainFilters($role, $domain),
                'result' => UserEditController::RESULTS[(string) ($_GET['result'] ?? '')] ?? null,
                'can_edit' => $editor_id !== null,
                'users' => $users,
                'page' => $page,
                'pages' => $pages,
                'previous_url' => $page > 1 ? $this->listUrl($role, $page - 1) : null,
                'next_url' => $page < $pages ? $this->listUrl($role, $page + 1) : null,
                'changes' => $changes,
            ]);
        });
    }

    /**
     * What a Superuser can do to a user, for the menu on their row.
     *
     * @return list<array{label: string, icon: string, title: string, url: string, danger: bool}>
     *                                                                                            Each action's label, icon, dialog title and address, and whether it takes something away.
     */
    private function actions(User $user, bool $isYou): array
    {
        $name = $user->fullName();
        $url = fn (?string $do): string => $this->adminUrl('user.php', ['u' => $user->user_id, 'do' => $do]);

        $actions = [['label' => 'Edit', 'icon' => 'pencil', 'title' => "Edit $name", 'url' => $url(null), 'danger' => false]];
        if ($user->deleted) {
            $actions[] = ['label' => 'Restore', 'icon' => 'undo', 'title' => "Restore $name", 'url' => $url('restore'), 'danger' => false];
        } else {
            $actions[] = ['label' => 'Reset password', 'icon' => 'key', 'title' => "Reset password for $name", 'url' => $url('reset-password'), 'danger' => false];
        }
        if (! $user->deleted && ! $isYou) {
            $actions[] = ['label' => 'Delete', 'icon' => 'trash', 'title' => "Delete $name", 'url' => $url('delete'), 'danger' => true];
        }

        return $actions;
    }

    /**
     * Links to show everyone, or only the users with one role.
     *
     * @return list<array{string, string, bool}>
     *                                           Each choice's label, address and whether it is the current one.
     */
    private function filters(string $role): array
    {
        $choices = [['All', $this->listUrl(''), $role === '']];
        foreach (User::ROLES as $each) {
            $choices[] = [$each, $this->listUrl($each), $role === $each];
        }

        return $choices;
    }

    /**
     * Links to show every email domain, or only those UserCheck found something about, keeping the role.
     *
     * @return list<array{string, string, bool}>
     *                                           Each choice's label, address and whether it is the current one.
     */
    private function domainFilters(string $role, string $domain): array
    {
        $choices = [['All', $this->listUrl($role, 1, ['domain' => '']), $domain === '']];
        foreach (DomainFilter::FILTERS as $key => $label) {
            $choices[] = [$label, $this->listUrl($role, 1, ['domain' => $key]), $domain === $key];
        }

        return $choices;
    }

    /**
     * The address of the list, filtered to a role and on a page, leaving out the defaults.
     *
     * The email domain filter in the query string is kept, unless $more changes it.
     *
     * @param  string  $role
     *                        The role to filter to, or '' for everyone.
     * @param  int  $page
     *                     The page of the list, from 1.
     * @param  array<string, string>  $more
     *                                       More query parameters.
     */
    private function listUrl(string $role, int $page = 1, array $more = []): string
    {
        return $this->adminUrl('users.php', array_merge(['role' => $role, 'domain' => self::domain(), 'page' => $page > 1 ? $page : null], $more));
    }

    /**
     * The email domain filter the list is limited to, from the query string only.
     */
    private static function domain(): string
    {
        return DomainFilter::fromQuery($_GET);
    }

    /**
     * The role the list is filtered to, from the query string only, as get_http_var() would also read the form's fields.
     */
    private static function role(): string
    {
        return in_array($_GET['role'] ?? '', User::ROLES, true) ? $_GET['role'] : '';
    }

    /**
     * The page of the list, from 1.
     */
    private static function pageNumber(): int
    {
        return max(1, (int) ($_GET['page'] ?? 1));
    }
}
