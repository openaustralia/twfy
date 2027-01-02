<?php

namespace OpenAustralia\TWFY\Debates;

use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use OpenAustralia\TWFY\Models\Hansard;

/**
 * The calendar around a week of a parliament's debates: its month and the months either side, with who sat each day.
 */
final class SittingWeek
{
    /**
     * Holds the week. Use calendarAround().
     *
     * @param  list<Carbon>  $months
     *                                The first day of the week's month and the months either side, for a calendar.
     * @param  Collection<string, list<DebatesHouse>>  $calendar
     *                                                            The shown houses that sat on each day of those months, by date as YYYY-MM-DD.
     * @param  Collection<string, bool>  $expected
     *                                              The days of those months the parliament was expected to sit but no house has debates for, by date as
     *                                              YYYY-MM-DD: true when the day has passed, so its debates may be missing, false when it is still to come.
     * @param  Carbon|null  $previousMonth
     *                                      The last sitting day, or expected one, before the week's month, or null.
     * @param  Carbon|null  $nextMonth
     *                                  The first sitting day, or expected one, after the week's month, else the next month's first day up to the end
     *                                  of next year, or null.
     */
    private function __construct(
        public readonly array $months,
        public readonly Collection $calendar,
        public readonly Collection $expected,
        public readonly ?Carbon $previousMonth,
        public readonly ?Carbon $nextMonth,
    ) {}

    /**
     * The week holding a date, with its calendar: its months, who sat on each day and the months either side.
     *
     * @param  list<DebatesHouse>  $houses
     *                                      The parliament's houses, the lower house first.
     * @param  DebatesHouse|null  $only
     *                                   The one house to show, or null for all of them.
     * @param  Carbon  $date
     *                        Any day of the week.
     * @param  ExpectedSittings|null  $expected
     *                                           The days the parliament was expected to sit, when known.
     */
    public static function calendarAround(array $houses, ?DebatesHouse $only, Carbon $date, ?ExpectedSittings $expected = null): self
    {
        return self::build($date->copy()->startOfWeek(Carbon::MONDAY), $houses, $only ? [$only] : $houses, $expected);
    }

    /**
     * The years to offer: each year with a sitting, and any year still to come up to next year.
     *
     * @param  list<int>  $majors
     *                             The hansard.major of each house shown.
     * @param  ExpectedSittings|null  $expected
     *                                           The days the parliament was expected to sit, when known.
     * @return Collection<int, Carbon>
     *                                 The last sitting day of each year with any, by year, latest year first, after any year still to come up to next
     *                                 year, as its first expected sitting day or 1 January.
     */
    public static function years(array $majors, ?ExpectedSittings $expected): Collection
    {
        $key = 'hansard.years.'.implode('-', $majors).($expected ? '.expected' : '');
        $years = HansardCache::remember($key, function () use ($majors, $expected): array {
            // The years still to come, up to next year, open at their first expected sitting so people can see what's ahead.
            $years = [];
            $last = self::closest($majors, '<=', '9999-12-31');
            for ($year = Carbon::now()->year + 1; $year > ($last?->year ?? Carbon::now()->year - 1); $year--) {
                $first = $expected?->after(Carbon::create($year - 1, 12, 31));
                $years[$year] = ($first && $first->year === $year ? $first : Carbon::create($year, 1, 1))->toDateString();
            }
            for ($latest = $last; $latest; $latest = self::closest($majors, '<', $latest->year.'-01-01')) {
                $years[$latest->year] = $latest->toDateString();
            }

            return $years;
        });

        return collect($years)->map(fn (string $date): Carbon => Carbon::parse($date));
    }

    /**
     * Holds a week, working out its calendar and the months either side.
     *
     * @param  Carbon  $start
     *                         The Monday.
     * @param  list<DebatesHouse>  $houses
     *                                      The parliament's houses.
     * @param  list<DebatesHouse>  $shown
     *                                     The houses to show.
     * @param  ExpectedSittings|null  $expected
     *                                           The days the parliament was expected to sit, when known.
     */
    private static function build(Carbon $start, array $houses, array $shown, ?ExpectedSittings $expected): self
    {
        $majors = array_map(fn (DebatesHouse $house): int => $house->major, $shown);

        // The week's month is the one its Thursday falls in, as most of its days do.
        $month = $start->copy()->addDays(3)->startOfMonth();
        $months = [$month->copy()->subMonth(), $month, $month->copy()->addMonth()];
        $calendar = collect();
        $loaded = collect();
        foreach ($houses as $house) {
            $sat = Hansard::where('major', $house->major)
                ->whereBetween('hdate', [$months[0]->toDateString(), $months[2]->copy()->endOfMonth()->toDateString()])
                ->distinct()
                ->pluck('hdate');
            foreach ($sat as $date) {
                $loaded[$date->toDateString()] = true;
                if (in_array($house, $shown, true)) {
                    $calendar[$date->toDateString()] = [...$calendar->get($date->toDateString(), []), $house];
                }
            }
        }
        $due = collect();
        if ($expected) {
            for ($date = $months[0]->copy(); $date->lte($months[2]->copy()->endOfMonth()); $date->addDay()) {
                if (! $loaded->has($date->toDateString()) && $expected->on($date)) {
                    $due[$date->toDateString()] = $date->isPast();
                }
            }
        }

        return new self(
            $months,
            $calendar,
            $due,
            self::latest(self::closest($majors, '<', $month->toDateString()), $expected?->before($month)),
            self::earliest(self::closest($majors, '>', $month->copy()->endOfMonth()->toDateString()), $expected?->after($month->copy()->endOfMonth()))
              ?? ($month->copy()->addMonth()->year <= Carbon::now()->year + 1 ? $month->copy()->addMonth() : null),
        );
    }

    /**
     * The later of two days, either of which may be missing.
     */
    private static function latest(?Carbon $one, ?Carbon $other): ?Carbon
    {
        return $one && $other ? $one->max($other) : $one ?? $other;
    }

    /**
     * The earlier of two days, either of which may be missing.
     */
    private static function earliest(?Carbon $one, ?Carbon $other): ?Carbon
    {
        return $one && $other ? $one->min($other) : $one ?? $other;
    }

    /**
     * The sitting day closest to a date on one side of it, in any of some houses.
     *
     * Each house is asked on its own, as MySQL reads only one end of the (major, hdate) index for a single major but
     * scans all of it for a list.
     *
     * @param  list<int>  $majors
     *                             The houses' hansard.major.
     * @param  string  $side
     *                        One of '<', '<=' or '>'.
     * @param  string  $date
     *                        The date, as YYYY-MM-DD.
     */
    public static function closest(array $majors, string $side, string $date): ?Carbon
    {
        $found = array_filter(array_map(
            fn (int $major): ?string => $side === '>'
              ? Hansard::where('major', $major)->where('hdate', $side, $date)->min('hdate')
              : Hansard::where('major', $major)->where('hdate', $side, $date)->max('hdate'),
            $majors,
        ));
        if ($found === []) {
            return null;
        }

        return Carbon::parse($side === '>' ? min($found) : max($found));
    }
}
