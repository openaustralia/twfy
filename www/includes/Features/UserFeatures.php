<?php

namespace OpenAustralia\TWFY\Features;

use Laravel\Pennant\Feature;
use OpenAustralia\TWFY\Models\User;

/**
 * Who can see what is not ready for everyone yet, built on Laravel Pennant.
 *
 * A feature is off unless someone is an Administrator or Superuser, who always see it so they can check it, or a
 * Superuser has turned it on for that person on the user's edit page. Pennant keeps those per-person choices in the
 * features table. Nothing is stored for a visitor who is not signed in.
 *
 * To launch a feature for everyone, take its check out of the code and remove the flag.
 */
class UserFeatures {

    public const STATE_PARLIAMENTS = 'state-parliaments';

    /**
     * Every feature a Superuser can turn on for a person, with what to call it.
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
     * Gives Pennant the features. They are off until a Superuser turns them on for a person.
     */
    public static function define(): void {
        foreach (array_keys(self::all()) as $feature) {
            Feature::define($feature, fn (): bool => false);
        }
    }

    /**
     * Whether a person can see a feature.
     *
     * @param \OpenAustralia\TWFY\Models\User|null $user
     *   The person, or null for a visitor who is not signed in.
     * @param string $feature
     *   The feature's name.
     */
    public static function enabledFor(?User $user, string $feature): bool {
        if ($user === null || !array_key_exists($feature, self::all())) {
            return false;
        }
        return self::seesEverything($user) || self::grantedTo($user, $feature);
    }

    /**
     * Whether the person using the site can see a feature, as a visitor who is not signed in, or the legacy login says.
     */
    public static function enabledForCurrentUser(string $feature): bool {
        global $THEUSER;

        if (!isset($THEUSER) || !$THEUSER->isloggedin()) {
            return false;
        }
        return self::enabledFor(User::find((int) $THEUSER->user_id()), $feature);
    }

    /**
     * Whether a Superuser has turned a feature on for a person.
     */
    public static function grantedTo(User $user, string $feature): bool {
        return Feature::for($user)->active($feature);
    }

    /**
     * Whether a person always sees every feature, because they are an Administrator or Superuser.
     */
    public static function seesEverything(User $user): bool {
        return in_array($user->status, ['Administrator', 'Superuser'], true);
    }

    /**
     * Turns each feature on for a person when it is in $chosen, and off when it is not.
     *
     * Turning one off removes the stored choice, so Pennant keeps no row for it.
     *
     * @param \OpenAustralia\TWFY\Models\User $user
     *   The person.
     * @param array<array-key, mixed> $chosen
     *   The features to turn on, as the edit form posted them. Anything that is not a known feature is ignored.
     */
    public static function change(User $user, array $chosen): void {
        foreach (array_keys(self::all()) as $feature) {
            if (isset($chosen[$feature]) && $chosen[$feature] === 'on') {
                Feature::for($user)->activate($feature);
            } else {
                Feature::for($user)->forget($feature);
            }
        }
    }

}
