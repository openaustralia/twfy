<?php

namespace OpenAustralia\TWFY\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * ApiKey Eloquent model.
 *
 * The created, disabled, expires_at and deleted_at dates are UTC, written by the database clock.
 *
 * @property int $id
 * @property int $user_id
 * @property string $api_key
 * @property string|null $name
 * @property int $commercial
 * @property string $created
 * @property string|null $disabled
 * @property string|null $expires_at
 * @property string|null $deleted_at
 * @property string $reason
 */
class ApiKey extends Model {

    /**
     * The expiries someone can choose for a new key, in days.
     */
    public const EXPIRY_DAYS = [30, 90, 365];

    public const NAME_MAX = 100;

    /**
     * The characters a key is made of: letters and digits, less O, 0, 1, I and l, which are easily mixed up.
     */
    private const KEY_ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz23456789';

    private const KEY_LENGTH = 24;

    protected $table = 'api_key';

    protected $fillable = [
        'user_id',
        'api_key',
        'name',
        'commercial',
        'created',
        'disabled',
        'expires_at',
        'deleted_at',
        'reason',
    ];

    protected $casts = [
        'commercial' => 'bool',
    ];

    /**
     * Makes a new key for someone, which expires after the given number of days.
     */
    public static function issue(int $userId, string $name, bool $commercial, string $reason, int $expiryDays): self {
        if (!in_array($expiryDays, self::EXPIRY_DAYS, true)) {
            throw new \InvalidArgumentException("Unsupported expiry: $expiryDays days");
        }

        return self::create([
            'user_id' => $userId,
            'api_key' => self::newKey(),
            'name' => $name,
            'commercial' => $commercial,
            'created' => DB::raw('NOW()'),
            'expires_at' => DB::raw("NOW() + INTERVAL $expiryDays DAY"),
            'reason' => $reason,
        ])->refresh();
    }

    /**
     * A random key, unused so far.
     */
    public static function newKey(): string {
        do {
            $key = '';
            for ($i = 0; $i < self::KEY_LENGTH; $i++) {
                $key .= self::KEY_ALPHABET[random_int(0, strlen(self::KEY_ALPHABET) - 1)];
            }
        } while (self::where('api_key', $key)->exists());

        return $key;
    }

    /**
     * The person the key belongs to.
     *
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo<User, ApiKey>
     *   The relationship.
     */
    public function user(): BelongsTo {
        return $this->belongsTo(User::class, 'user_id', 'user_id');
    }

    /**
     * The calls made with the key.
     *
     * @return \Illuminate\Database\Eloquent\Relations\HasMany<ApiStat, ApiKey>
     *   The relationship.
     */
    public function stats(): HasMany {
        return $this->hasMany(ApiStat::class, 'api_key', 'api_key');
    }

    /**
     * Keys their owner hasn't deleted.
     *
     * @param \Illuminate\Database\Eloquent\Builder<ApiKey> $query
     *   The query to narrow.
     *
     * @return \Illuminate\Database\Eloquent\Builder<ApiKey>
     *   The same query, without deleted keys.
     */
    public function scopeNotDeleted(Builder $query): Builder {
        return $query->whereNull('deleted_at');
    }

    /**
     * Deletes the key: it stops working at once, but stays in the table so its usage still adds up.
     */
    public function softDelete(): void {
        $this->update(['deleted_at' => DB::raw('NOW()')]);
        $this->refresh();
    }

    /**
     * Whether its owner has deleted the key.
     */
    public function isDeleted(): bool {
        return $this->deleted_at !== null;
    }

    /**
     * Whether the key has passed its expiry. A key with none never expires.
     */
    public function isExpired(): bool {
        $expiry = $this->expiry();

        return $expiry !== null && $expiry->isPast();
    }

    /**
     * What the key is for: commercial or non-commercial use, or neither for an old key that stored -1.
     */
    public function useLabel(): string {
        return match ((int) $this->getRawOriginal('commercial')) {
            1 => 'Commercial use',
            -1 => 'Use not recorded',
            default => 'Non-commercial use',
        };
    }

    /**
     * When the key expires, in the site's time zone, or null if it never does.
     */
    public function expiry(): ?Carbon {
        return self::fromUtc($this->expires_at);
    }

    /**
     * When the key was made, in the site's time zone.
     */
    public function createdAt(): ?Carbon {
        return self::fromUtc($this->created);
    }

    /**
     * Reads a UTC date the database wrote, in the site's time zone.
     */
    private static function fromUtc(?string $value): ?Carbon {
        if ($value === null || $value === '') {
            return null;
        }

        return Carbon::parse($value, 'UTC')->setTimezone(date_default_timezone_get());
    }

}
