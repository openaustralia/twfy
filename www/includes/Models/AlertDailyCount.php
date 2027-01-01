<?php

namespace OpenAustralia\TWFY\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Expression;
use Illuminate\Support\Carbon;

/**
 * The alert emails sent, and the alerts and subscribers gained and lost, on one Sydney day.
 *
 * Days are Sydney's because the mailer runs at 10am there, which is the day before in UTC during daylight saving.
 *
 * @property Carbon $date
 * @property int $emails_sent
 * @property int $alerts_added
 * @property int $alerts_deleted
 * @property int $subscribers_added
 * @property int $subscribers_lost
 */
class AlertDailyCount extends Model
{
    public const TIMEZONE = 'Australia/Sydney';

    /**
     * The columns that hold a count, in the order the admin report shows them.
     */
    public const COUNTS = ['emails_sent', 'alerts_added', 'alerts_deleted', 'subscribers_added', 'subscribers_lost'];

    protected $table = 'alert_daily_counts';

    protected $primaryKey = 'date';

    protected $keyType = 'string';

    public $incrementing = false;

    // The database fills created_at and updated_at, as PHP's clock is not the database's (#1040).
    public $timestamps = false;

    protected $fillable = ['date', ...self::COUNTS];

    protected $casts = [
        'date' => 'date',
        'emails_sent' => 'integer',
        'alerts_added' => 'integer',
        'alerts_deleted' => 'integer',
        'subscribers_added' => 'integer',
        'subscribers_lost' => 'integer',
    ];

    /**
     * Counts an alert that started, and its address if that has no other active alert.
     */
    public static function alertStarted(Alert $alert): void
    {
        self::attempt(fn () => self::addOne('alerts_added', self::isOnlyActiveAlert($alert) ? 'subscribers_added' : null));
    }

    /**
     * Counts an alert that stopped, and its address if that has no other active alert.
     */
    public static function alertStopped(Alert $alert): void
    {
        self::attempt(fn () => self::addOne('alerts_deleted', self::isOnlyActiveAlert($alert) ? 'subscribers_lost' : null));
    }

    /**
     * Counts an alert email that was sent.
     */
    public static function emailSent(): void
    {
        self::attempt(fn () => self::addOne('emails_sent'));
    }

    /**
     * Counts for the days from $from to $to, both included.
     *
     * @param  Builder<AlertDailyCount>  $query
     * @return Builder<AlertDailyCount>
     */
    public function scopeBetweenDays(Builder $query, string $from, string $to): Builder
    {
        return $query->whereBetween('date', [$from, $to]);
    }

    private static function isOnlyActiveAlert(Alert $alert): bool
    {
        return ! Alert::query()->active()->where('email', $alert->email)->whereKeyNot($alert->alert_id)->exists();
    }

    /**
     * Runs a count. A failure is reported, not thrown, so it never stops an alert or email.
     *
     * @param  \Closure(): void  $count
     */
    private static function attempt(\Closure $count): void
    {
        try {
            $count();
        } catch (\Throwable $e) {
            \Sentry\captureException($e);
        }
    }

    /**
     * Adds one to each of today's named counts.
     */
    private static function addOne(?string ...$columns): void
    {
        $columns = array_filter($columns);
        self::query()->upsert(
            [['date' => Carbon::now(self::TIMEZONE)->toDateString()] + array_fill_keys($columns, 1)],
            ['date'],
            array_combine($columns, array_map(fn (string $column) => new Expression("$column + 1"), $columns))
        );
    }
}
