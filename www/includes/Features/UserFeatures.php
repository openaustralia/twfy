<?php

namespace OpenAustralia\TWFY\Features;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Laravel\Pennant\Feature;
use Laravel\Pennant\PendingScopedFeatureInteraction;
use OpenAustralia\TWFY\Models\User;

/**
 * Which features are on, built on Laravel Pennant's features table.
 *
 * A feature has a value for the whole site, off until a Superuser switches it on in the admin pages. A Superuser can
 * also set it on or off for one person, which wins over the site's value until they remove it.
 *
 * Reads go straight to the table instead of through Pennant's Feature::active(), as Pennant saves a value for
 * everyone it checks, so a person would have a row they never asked for, and it would keep that value when the site's
 * changes.
 *
 * To launch a feature for everyone, take its check out of the code and remove the flag.
 */
class UserFeatures {

    public const STATE_PARLIAMENTS = 'state-parliaments';

    /**
     * The scope the site's own value is saved under.
     */
    private const SITE = 'site';

    /**
     * Every feature, with what to call it.
     *
     * @return array<string, string>
     *   The names of the features, with their labels.
     */
    public static function all(): array {
        return [
            self::STATE_PARLIAMENTS => 'State parliaments',
        ];
    }

    /**
     * Gives Pennant the features, which are off until someone switches them on.
     */
    public static function define(): void {
        foreach (array_keys(self::all()) as $feature) {
            Feature::define($feature, fn (): bool => false);
        }
    }

    /**
     * Whether a person can see a feature: their own setting if a Superuser gave them one, otherwise the site's.
     *
     * @param \OpenAustralia\TWFY\Models\User|null $user
     *   The person, or null for a visitor who is not signed in.
     * @param string $feature
     *   The feature's name.
     */
    public static function enabledFor(?User $user, string $feature): bool {
        if (!array_key_exists($feature, self::all())) {
            return false;
        }
        return ($user === null ? null : self::override($user, $feature)) ?? self::siteEnabled($feature);
    }

    /**
     * Whether the person using the site can see a feature, whether or not they are signed in.
     */
    public static function enabledForCurrentUser(string $feature): bool {
        global $THEUSER;

        $signedIn = isset($THEUSER) && $THEUSER->isloggedin();
        return self::enabledFor($signedIn ? User::find((int) $THEUSER->user_id()) : null, $feature);
    }

    /**
     * Whether a feature is on for the whole site.
     */
    public static function siteEnabled(string $feature): bool {
        return self::stored($feature, self::SITE) === true;
    }

    /**
     * Switches a feature on or off for the whole site.
     */
    public static function setSite(string $feature, bool $on): void {
        self::save(Feature::for(self::SITE), $feature, $on);
    }

    /**
     * A person's own setting for a feature, or null when they follow the site.
     */
    public static function override(User $user, string $feature): ?bool {
        return self::stored($feature, self::scopeOf($user->user_id));
    }

    /**
     * Sets a feature on or off for one person, whatever the site's value is.
     */
    public static function setOverride(User $user, string $feature, bool $on): void {
        self::save(Feature::for($user), $feature, $on);
    }

    /**
     * Takes a person's own setting away, so they follow the site again.
     */
    public static function removeOverride(User $user, string $feature): void {
        Feature::for($user)->forget($feature);
    }

    /**
     * Every setting a person has been given, by feature and then name.
     *
     * @return \Illuminate\Support\Collection<int, array{user: \OpenAustralia\TWFY\Models\User, feature: string, label: string, on: bool}>
     *   The settings, for people who still exist.
     */
    public static function overrides(): Collection {
        $rows = DB::table('features')
          ->whereIn('name', array_keys(self::all()))
          ->where('scope', 'like', '%|%')
          ->orderBy('name')
          ->get()
          ->filter(fn (object $row): bool => str_starts_with($row->scope, User::class . '|'));
        $users = User::whereIn('user_id', $rows->map(fn (object $row): int => (int) substr($row->scope, strlen(User::class) + 1)))->get()->keyBy('user_id');

        return $rows
          ->map(fn (object $row): ?array => ($user = $users->get((int) substr($row->scope, strlen(User::class) + 1))) === null ? null : [
              'user' => $user,
              'feature' => $row->name,
              'label' => self::all()[$row->name],
              'on' => json_decode($row->value) === true,
          ])
          ->filter()
          ->sortBy(fn (array $override): string => $override['label'] . ' ' . $override['user']->fullName())
          ->values();
    }

    /**
     * The value saved for a feature and scope, or null when there is none.
     */
    private static function stored(string $feature, string $scope): ?bool {
        $value = DB::table('features')->where('name', $feature)->where('scope', $scope)->value('value');
        return $value === null ? null : json_decode($value) === true;
    }

    /**
     * The scope Pennant saves a person's settings under.
     */
    private static function scopeOf(int $user_id): string {
        return User::class . '|' . $user_id;
    }

    /**
     * Saves a feature as on or off for a scope.
     *
     * @param \Laravel\Pennant\PendingScopedFeatureInteraction $scope
     *   Pennant's handle for the scope.
     * @param string $feature
     *   The feature's name.
     * @param bool $on
     *   Whether it is on.
     */
    private static function save(PendingScopedFeatureInteraction $scope, string $feature, bool $on): void {
        if (!array_key_exists($feature, self::all())) {
            return;
        }
        $on ? $scope->activate($feature) : $scope->deactivate($feature);
    }

}
