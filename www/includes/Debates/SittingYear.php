<?php

namespace OpenAustralia\TWFY\Debates;

use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use OpenAustralia\TWFY\Models\Hansard;

/**
 * A year of a parliament's sitting days, for a calendar: which houses sat each day, and which days they were expected to.
 */
final class SittingYear
{
    /**
     * Holds the year. Use of().
     *
     * @param  int  $year
     *                     The year.
     * @param  list<Carbon>  $months
     *                                The first day of each of its months.
     * @param  Collection<string, list<DebatesHouse>>  $calendar
     *                                                            The shown houses that sat on each day, by date as YYYY-MM-DD.
     * @param  Collection<string, bool>  $expected
     *                                              The days the parliament was expected to sit but no house has debates for, by date as YYYY-MM-DD: true when
     *                                              the day has passed, so its debates may be missing, false when it is still to come.
     * @param  Collection<int, Carbon>  $years
     *                                          The years to offer, latest first. See SittingWeek::years().
     */
    private function __construct(
        public readonly int $year,
        public readonly array $months,
        public readonly Collection $calendar,
        public readonly Collection $expected,
        public readonly Collection $years,
    ) {}

    /**
     * A year's sitting days, or the latest year with a sitting when no year is given.
     *
     * @param  list<DebatesHouse>  $houses
     *                                      The parliament's houses, the lower house first.
     * @param  DebatesHouse|null  $only
     *                                   The one house to show, or null for all of them.
     * @param  int|null  $year
     *                          The year to show.
     * @param  ExpectedSittings|null  $expected
     *                                           The days the parliament was expected to sit, when known.
     */
    public static function of(array $houses, ?DebatesHouse $only, ?int $year, ?ExpectedSittings $expected = null): self
    {
        $shown = $only ? [$only] : $houses;
        $majors = array_map(fn (DebatesHouse $house): int => $house->major, $shown);
        $year ??= HansardCache::remember('hansard.latest.'.implode('-', $majors), fn (): ?int => SittingWeek::closest($majors, '<=', '9999-12-31')?->year) ?? Carbon::now()->year;
        $first = Carbon::create($year, 1, 1);
        $last = $first->copy()->endOfYear();

        $calendar = collect();
        $loaded = collect();
        foreach ($houses as $house) {
            $sat = HansardCache::remember("hansard.sat.{$house->major}.{$year}", fn (): array => Hansard::where('major', $house->major)
                ->whereBetween('hdate', [$first->toDateString(), $last->toDateString()])
                ->distinct()
                ->pluck('hdate')
                ->map(fn (Carbon $date): string => $date->toDateString())
                ->all());
            foreach ($sat as $date) {
                $loaded[$date] = true;
                if (in_array($house->key, array_column($shown, 'key'), true)) {
                    $calendar[$date] = [...$calendar->get($date, []), $house];
                }
            }
        }
        $due = collect();
        if ($expected) {
            for ($date = $first->copy(); $date->lte($last); $date->addDay()) {
                if (! $loaded->has($date->toDateString()) && $expected->on($date)) {
                    $due[$date->toDateString()] = $date->isPast();
                }
            }
        }

        return new self(
            $year,
            array_map(fn (int $month): Carbon => Carbon::create($year, $month, 1), range(1, 12)),
            $calendar,
            $due,
            SittingWeek::years($majors, $expected),
        );
    }

    /**
     * The closest earlier year to offer, or null.
     */
    public function previous(): ?int
    {
        return $this->years->keys()->filter(fn (int $year): bool => $year < $this->year)->max();
    }

    /**
     * The closest later year to offer, or null.
     */
    public function next(): ?int
    {
        return $this->years->keys()->filter(fn (int $year): bool => $year > $this->year)->min();
    }
}
