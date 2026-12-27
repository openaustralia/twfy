<?php

namespace OpenAustralia\TWFY\Alerts;

use Illuminate\Support\Carbon;
use OpenAustralia\TWFY\Models\AlertDailyCount;

/**
 * The rows of the admin report on email alerts per day.
 */
class DailyCountReport
{
    /**
     * The counts the report shows, in order.
     */
    public const COUNTS = ['emails_sent', 'alerts_added', 'alerts_deleted', 'subscribers_added', 'subscribers_lost'];

    /**
     * Each day's counts, newest first.
     *
     * A day with nothing to count is all zeros, but days before counting began are left out.
     *
     * @return list<array<string, int|string>>
     *                                         Each with its 'day' and COUNTS.
     */
    public static function days(string $from, string $to): array
    {
        $firstDay = AlertDailyCount::query()->min('date');
        if ($firstDay === null) {
            return [];
        }

        $rows = AlertDailyCount::query()->betweenDays($from, $to)->get()
            ->keyBy(fn (AlertDailyCount $row): string => $row->date->toDateString());
        $days = [];
        for ($day = $to; $day >= max($from, $firstDay); $day = Carbon::parse($day, 'UTC')->subDay()->toDateString()) {
            $row = ['day' => $day];
            foreach (self::COUNTS as $count) {
                $row[$count] = $rows->get($day)->$count ?? 0;
            }
            $days[] = $row;
        }

        return $days;
    }

    /**
     * Each count added up over some days.
     *
     * @param  list<array<string, int|string>>  $days
     * @return array<string, int>
     */
    public static function totals(array $days): array
    {
        $totals = [];
        foreach (self::COUNTS as $count) {
            $totals[$count] = array_sum(array_column($days, $count));
        }

        return $totals;
    }
}
