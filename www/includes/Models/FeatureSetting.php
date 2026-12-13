<?php

namespace OpenAustralia\TWFY\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;

/**
 * A feature's saved value for one scope: the whole site, or one user. It is a row of Laravel Pennant's features table.
 *
 * Pennant writes these rows. Read them here, as Pennant's own reads save a row for everyone they check.
 *
 * @property string $name
 *   The feature's name.
 * @property string $scope
 *   The site's scope, or the user's, as Pennant saves it: the User class, a bar and the user's id.
 * @property string $value
 *   The value as JSON.
 * @property-read bool $enabled
 *   Whether the value is true.
 * @property-read int|null $user_id
 *   The user the row is for, or null for the site's.
 */
class FeatureSetting extends Model {

    /**
     * The scope the site's own value is saved under.
     */
    public const SITE = 'site';

    /**
     * What a user's scope starts with, before their id.
     */
    private const USER_PREFIX = User::class . '|';

    protected $table = 'features';

    /**
     * Whether the feature is on.
     */
    protected function enabled(): Attribute {
        return Attribute::get(fn (mixed $value, array $attributes): bool => json_decode($attributes['value']) === true);
    }

    /**
     * The id of the user a row is for, or null when it is not for a user.
     */
    protected function userId(): Attribute {
        return Attribute::get(fn (mixed $value, array $attributes): ?int => str_starts_with($attributes['scope'], self::USER_PREFIX) ? (int) substr($attributes['scope'], strlen(self::USER_PREFIX)) : null);
    }

    /**
     * The scope Pennant saves a user's values under.
     */
    public static function userScope(int $user_id): string {
        return self::USER_PREFIX . $user_id;
    }

    /**
     * Rows for one feature and scope.
     *
     * @param \Illuminate\Database\Eloquent\Builder<\OpenAustralia\TWFY\Models\FeatureSetting> $query
     *   The query.
     * @param string $feature
     *   The feature's name.
     * @param string $scope
     *   The scope.
     *
     * @return \Illuminate\Database\Eloquent\Builder<\OpenAustralia\TWFY\Models\FeatureSetting>
     *   The query.
     */
    public function scopeFor(Builder $query, string $feature, string $scope): Builder {
        return $query->where('name', $feature)->where('scope', $scope);
    }

    /**
     * Rows saved for users, not the site.
     *
     * @param \Illuminate\Database\Eloquent\Builder<\OpenAustralia\TWFY\Models\FeatureSetting> $query
     *   The query.
     *
     * @return \Illuminate\Database\Eloquent\Builder<\OpenAustralia\TWFY\Models\FeatureSetting>
     *   The query.
     */
    public function scopeOfUsers(Builder $query): Builder {
        // LIKE would read the backslashes in the class name as escapes.
        return $query->whereRaw('LEFT(scope, ?) = ?', [strlen(self::USER_PREFIX), self::USER_PREFIX]);
    }

}
