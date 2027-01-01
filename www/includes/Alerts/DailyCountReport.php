<?php

namespace OpenAustralia\TWFY\Alerts;

use Carbon\CarbonInterface;
use Carbon\CarbonPeriod;
use Illuminate\Support\Collection;
use OpenAustralia\TWFY\Models\AlertDailyCount;

/**
 * The rows of the admin report on email alerts per day.
 */
class DailyCountReport
{
    /**
     * Each day's counts, newest first.
     *
     * A day with nothing to count is all zeros, but days before counting began are left out.
     *
     * @return Collection<int, AlertDailyCount>
     */
    public static function days(string $from, string $to): Collection
    {
        $firstDay = AlertDailyCount::query()->min('date');
        if ($firstDay === null) {
            return new Collection;
        }

        $rows = AlertDailyCount::query()->betweenDays($from, $to)->get()
            ->keyBy(fn (AlertDailyCount $row): string => $row->date->toDateString());
        $zeros = array_fill_keys(AlertDailyCount::COUNTS, 0);

        return Collection::make(CarbonPeriod::create(max($from, $firstDay), $to))
            ->map(fn (CarbonInterface $day): AlertDailyCount => $rows->get($day->toDateString()) ?? new AlertDailyCount(['date' => $day] + $zeros))
            ->reverse()
            ->values();
    }
}
