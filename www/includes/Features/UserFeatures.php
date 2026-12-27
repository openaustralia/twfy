<?php

namespace OpenAustralia\TWFY\Features;

use Illuminate\Support\Collection;
use Laravel\Pennant\Feature;
use Laravel\Pennant\PendingScopedFeatureInteraction;
use OpenAustralia\TWFY\Models\FeatureSetting;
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
class UserFeatures
{
    public const STATE_PARLIAMENTS = 'state-parliaments';

    public const EMAIL_DOMAIN_CHECKS = 'email-domain-checks';

    public const ALERT_EMAILS = 'alert-emails';

    /**
     * Every feature, with what to call it.
     *
     * @return array<string, string>
     *                               The names of the features, with their labels.
     */
    public static function all(): array
    {
        return [
            self::STATE_PARLIAMENTS => 'State parliaments',
            self::EMAIL_DOMAIN_CHECKS => 'Email domain checks',
            self::ALERT_EMAILS => 'New alert emails',
        ];
    }

    /**
     * Gives Pennant the features, which are off until someone switches them on.
     */
    public static function define(): void
    {
        foreach (array_keys(self::all()) as $feature) {
            Feature::define($feature, fn (): bool => false);
        }
    }

    /**
     * Whether a person can see a feature: their own setting if a Superuser gave them one, otherwise the site's.
     *
     * @param  User|null  $user
     *                           The person, or null for a visitor who is not signed in.
     * @param  string  $feature
     *                           The feature's name.
     */
    public static function enabledFor(?User $user, string $feature): bool
    {
        if (! array_key_exists($feature, self::all())) {
            return false;
        }

        return ($user === null ? null : self::override($user, $feature)) ?? self::siteEnabled($feature);
    }

    /**
     * Whether the person using the site can see a feature, whether or not they are signed in.
     */
    public static function enabledForCurrentUser(string $feature): bool
    {
        global $THEUSER;

        $signedIn = isset($THEUSER) && $THEUSER->isloggedin();

        return self::enabledFor($signedIn ? User::find((int) $THEUSER->user_id()) : null, $feature);
    }

    /**
     * Whether a feature is on for the whole site.
     */
    public static function siteEnabled(string $feature): bool
    {
        return self::stored($feature, FeatureSetting::SITE) === true;
    }

    /**
     * Switches a feature on or off for the whole site.
     */
    public static function setSite(string $feature, bool $on): void
    {
        self::save(Feature::for(FeatureSetting::SITE), $feature, $on);
    }

    /**
     * A person's own setting for a feature, or null when they follow the site.
     */
    public static function override(User $user, string $feature): ?bool
    {
        return self::stored($feature, FeatureSetting::userScope($user->user_id));
    }

    /**
     * Sets a feature on or off for one person, whatever the site's value is.
     */
    public static function setOverride(User $user, string $feature, bool $on): void
    {
        self::save(Feature::for($user), $feature, $on);
    }

    /**
     * Takes a person's own setting away, so they follow the site again.
     */
    public static function removeOverride(User $user, string $feature): void
    {
        Feature::for($user)->forget($feature);
    }

    /**
     * Every setting a person has been given, by feature and then name.
     *
     * @return Collection<int, array{user: User, feature: string, label: string, on: bool}>
     *                                                                                      The settings, for people who still exist.
     */
    public static function overrides(): Collection
    {
        $settings = FeatureSetting::query()->ofUsers()->whereIn('name', array_keys(self::all()))->get();
        $users = User::findMany($settings->pluck('user_id'))->keyBy('user_id');

        return $settings
            ->filter(fn (FeatureSetting $setting): bool => $users->has($setting->user_id))
            ->map(fn (FeatureSetting $setting): array => [
                'user' => $users[$setting->user_id],
                'feature' => $setting->name,
                'label' => self::all()[$setting->name],
                'on' => $setting->enabled,
            ])
            ->sortBy(fn (array $override): string => $override['label'].' '.$override['user']->fullName())
            ->values();
    }

    /**
     * The value saved for a feature and scope, or null when there is none.
     */
    private static function stored(string $feature, string $scope): ?bool
    {
        return FeatureSetting::for($feature, $scope)->first()?->enabled;
    }

    /**
     * Saves a feature as on or off for a scope.
     *
     * @param  PendingScopedFeatureInteraction  $scope
     *                                                  Pennant's handle for the scope.
     * @param  string  $feature
     *                           The feature's name.
     * @param  bool  $on
     *                    Whether it is on.
     */
    private static function save(PendingScopedFeatureInteraction $scope, string $feature, bool $on): void
    {
        if (! array_key_exists($feature, self::all())) {
            return;
        }
        $on ? $scope->activate($feature) : $scope->deactivate($feature);
    }
}
