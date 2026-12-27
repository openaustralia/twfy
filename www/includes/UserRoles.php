<?php

namespace OpenAustralia\TWFY;

use Illuminate\Database\Eloquent\Collection;
use OpenAustralia\TWFY\EmailDomains\DomainFilter;
use OpenAustralia\TWFY\Models\User;
use OpenAustralia\TWFY\Models\UserRoleChange;

/**
 * Listing users with their roles, and changing a role, for the admin Users page.
 */
class UserRoles
{
    public const PER_PAGE = 100;

    /**
     * One page of users, ordered by name.
     *
     * @param  int  $page
     *                     The page, from 1.
     * @param  string|null  $role
     *                             Only users with this role, or everyone when null.
     * @param  string  $domain
     *                          Only users whose email domain passes this DomainFilter, or everyone when empty.
     * @return Collection<int, User>
     *                               The users.
     */
    public static function page(int $page, ?string $role = null, string $domain = ''): Collection
    {
        return DomainFilter::apply(User::withRole($role), $domain)
            ->orderBy('lastname')->orderBy('firstname')->orderBy('user_id')
            ->forPage(max(1, $page), self::PER_PAGE)
            ->get(['user_id', 'firstname', 'lastname', 'email', 'status', 'confirmed', 'deleted']);
    }

    /**
     * The number of pages of users.
     *
     * @param  string|null  $role
     *                             Only users with this role, or everyone when null.
     * @param  string  $domain
     *                          Only users whose email domain passes this DomainFilter, or everyone when empty.
     */
    public static function pages(?string $role = null, string $domain = ''): int
    {
        return max(1, (int) ceil(DomainFilter::apply(User::withRole($role), $domain)->count() / self::PER_PAGE));
    }

    /**
     * The most recent role changes, newest first, with both users.
     *
     * @return Collection<int, UserRoleChange>
     *                                         The changes.
     */
    public static function recentChanges(int $limit = 20): Collection
    {
        return UserRoleChange::with(['user:user_id,firstname,lastname', 'changedBy:user_id,firstname,lastname'])
            ->orderByDesc('id')
            ->limit($limit)
            ->get();
    }

    /**
     * The token a form carries, so another site can't post it for a signed-in user.
     *
     * It is keyed by the user's stored password hash, so it needs no new secret and changes with their password.
     * The login cookie holds an md5 of that hash, not the hash, so the cookie can't be used to make one.
     *
     * The purpose names the form the token is for, so a token from one form is no good for another.
     */
    public static function token(int $user_id, string $password_hash, string $purpose): string
    {
        return hash_hmac('sha256', $purpose.':'.$user_id, $password_hash);
    }

    /**
     * Changes a user's role and records who changed it, unless they already have it.
     *
     * The caller checks that a Superuser is asking, that it isn't for themselves, and that the role is one of User::ROLES.
     */
    public static function change(User $user, string $role, int $changedBy): void
    {
        $from = (string) $user->status;
        if ($from === $role) {
            return;
        }
        $user->getConnection()->transaction(function () use ($user, $changedBy, $from, $role): void {
            $user->update(['status' => $role]);
            UserRoleChange::create(['user_id' => $user->user_id, 'changed_by' => $changedBy, 'from_role' => $from, 'to_role' => $role]);
        });
    }
}
