<?php

namespace OpenAustralia\TWFY\Debates;

use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use OpenAustralia\TWFY\Enums\HansardType;
use OpenAustralia\TWFY\Models\Epobject;
use OpenAustralia\TWFY\Models\Hansard;
use OpenAustralia\TWFY\Models\Member;
use OpenAustralia\TWFY\Support\StoredText;

/**
 * A week of a parliament's debates, Monday to Sunday: which houses sat each day, what they debated, and who spoke.
 */
final class SittingWeek
{
    /**
     * Holds the week. Use around().
     *
     * @param  Carbon  $start
     *                         The Monday.
     * @param  Collection<int, array<string, mixed>>  $days
     *                                                       Each day of the week. See day().
     * @param  Carbon|null  $previous
     *                                 A sitting day, or an expected one, of the closest earlier week that has one, or null.
     * @param  Carbon|null  $next
     *                             A sitting day, or an expected one, of the closest later week that has one, or null.
     * @param  Collection<int, Carbon>  $years
     *                                          The last sitting day of each year with any, by year, latest year first, after any year still to come up to next
     *                                          year, as its first expected sitting day or 1 January.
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
        public readonly Carbon $start,
        public readonly Collection $days,
        public readonly ?Carbon $previous,
        public readonly ?Carbon $next,
        public readonly Collection $years,
        public readonly array $months,
        public readonly Collection $calendar,
        public readonly Collection $expected,
        public readonly ?Carbon $previousMonth,
        public readonly ?Carbon $nextMonth,
    ) {}

    /**
     * The week holding a date, or the latest week with a sitting when no date is given.
     *
     * @param  list<DebatesHouse>  $houses
     *                                      The parliament's houses, the lower house first.
     * @param  DebatesHouse|null  $only
     *                                   The one house to show, or null for all of them.
     * @param  Carbon|null  $date
     *                             Any day of the week to show.
     * @param  ExpectedSittings|null  $expected
     *                                           The days the parliament was expected to sit, when known.
     * @return self|null
     *                   The week, or null when none of the houses' debates are loaded.
     */
    public static function around(array $houses, ?DebatesHouse $only, ?Carbon $date, ?ExpectedSittings $expected = null): ?self
    {
        $shown = $only ? [$only] : $houses;
        $majors = array_map(fn (DebatesHouse $house): int => $house->major, $shown);
        $date ??= self::closest($majors, '<=', '9999-12-31');
        if ($date === null) {
            return null;
        }
        $start = $date->copy()->startOfWeek(Carbon::MONDAY);
        $end = $start->copy()->addDays(6);

        $rows = Hansard::query()
            ->whereIn('major', array_map(fn (DebatesHouse $house): int => $house->major, $houses))
            ->whereBetween('hdate', [$start->toDateString(), $end->toDateString()])
            ->orderBy('hpos')
            ->get(['epobject_id', 'gid', 'htype', 'section_id', 'speaker_id', 'hdate', 'major'])
            ->groupBy([fn (Hansard $row): string => $row->hdate->toDateString(), 'major']);
        $headings = Epobject::whereIn('epobject_id', $rows->flatten()->whereIn('htype', [HansardType::MajorHeading->value, HansardType::MinorHeading->value])->pluck('epobject_id'))->pluck('body', 'epobject_id');
        $members = Member::whereIn('member_id', $rows->flatten()->where('htype', HansardType::Speech->value)->pluck('speaker_id')->unique())->get()->keyBy('member_id');

        $days = collect(range(0, 6))->map(function (int $offset) use ($start, $rows, $houses, $shown, $headings, $members): array {
            $day = $start->copy()->addDays($offset);
            $sitting = $rows->get($day->toDateString(), collect());

            return self::day($day, $houses, $shown, $sitting, $headings, $members);
        });

        $years = self::years($majors, $expected);

        return self::build($start, $days, $years, $houses, $shown, $expected);
    }

    /**
     * The week holding a date with only its calendar: its months, who sat on each day and the months either side.
     *
     * For a page that shows the calendar but not the week, so it skips the week's debates, speakers and years.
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
        return self::build($date->copy()->startOfWeek(Carbon::MONDAY), collect(), collect(), $houses, $only ? [$only] : $houses, $expected);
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
     * Holds a week, working out its calendar and the weeks and months either side.
     *
     * @param  Carbon  $start
     *                         The Monday.
     * @param  Collection<int, array<string, mixed>>  $days
     *                                                       Each day of the week, or none.
     * @param  Collection<int, Carbon>  $years
     *                                          The years to offer, or none.
     * @param  list<DebatesHouse>  $houses
     *                                      The parliament's houses.
     * @param  list<DebatesHouse>  $shown
     *                                     The houses to show.
     * @param  ExpectedSittings|null  $expected
     *                                           The days the parliament was expected to sit, when known.
     */
    private static function build(Carbon $start, Collection $days, Collection $years, array $houses, array $shown, ?ExpectedSittings $expected): self
    {
        $majors = array_map(fn (DebatesHouse $house): int => $house->major, $shown);
        $end = $start->copy()->addDays(6);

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
            $start,
            $days,
            self::latest(self::closest($majors, '<', $start->toDateString()), $expected?->before($start)),
            self::earliest(self::closest($majors, '>', $end->toDateString()), $expected?->after($end)),
            $years,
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
     * A heading for the week, such as "Parliament debates for the week of 2 March 2026 in the Senate".
     *
     * @param  string  $parliament
     *                              The parliament, such as "Parliament" or "New South Wales Parliament".
     * @param  list<DebatesHouse>  $shown
     *                                     The houses shown.
     */
    public function title(string $parliament, array $shown): string
    {
        $names = array_map(fn (DebatesHouse $house): string => 'the '.$house->name, $shown);

        return $parliament.' debates for the week of '.$this->start->format('j F Y').' in '.implode(' and ', $names);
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

    /**
     * One day of the week.
     *
     * @param  Carbon  $day
     *                       The day.
     * @param  list<DebatesHouse>  $houses
     *                                      Every house of the parliament.
     * @param  list<DebatesHouse>  $shown
     *                                     The houses to show.
     * @param  Collection<int, Collection<int, Hansard>>  $sitting
     *                                                              The day's items, by major.
     * @param  Collection<int, string>  $headings
     *                                             The text of the week's headings and topics, by epobject_id.
     * @param  Collection<int, Member>  $members
     *                                            The week's speakers, by member_id.
     * @return array{date: Carbon, sat: list<DebatesHouse>, houses: list<array<string, mixed>>, people: list<array<string, mixed>>, speeches: int}
     *                                                                                                                                             The day, the houses that sat, each shown house that sat with its proceedings, everyone who spoke in the
     *                                                                                                                                             shown houses, most speeches first, and how many speeches they gave.
     */
    private static function day(Carbon $day, array $houses, array $shown, Collection $sitting, Collection $headings, Collection $members): array
    {
        $speeches = collect();
        $sat = [];
        foreach ($shown as $house) {
            $items = $sitting->get($house->major);
            if ($items === null) {
                continue;
            }
            // A day can take up the same business several times, such as a bill at a time, so each name is listed once.
            $proceedings = $items
                ->groupBy(fn (Hansard $row): int => $row->type === HansardType::MajorHeading ? $row->epobject_id : $row->section_id, true)
                ->map(fn (Collection $rows, int $id): array => ['id' => $id, 'title' => StoredText::plain((string) ($headings[$id] ?? '')) ?: 'Proceedings', 'rows' => $rows])
                ->groupBy('title')
                ->map(function (Collection $sections, string $title) use ($house, $day, $members, $headings): array {
                    $rows = $sections->pluck('rows')->flatten();
                    $spoken = $rows->where('htype', HansardType::Speech->value);
                    $first = $sections->first();
                    $heading = $first['rows']->firstWhere('epobject_id', $first['id']);

                    return [
                        'title' => $title,
                        'url' => $heading ? $house->proceedingUrl($day, $heading) : $house->dayUrl($day),
                        'speeches' => $spoken->count(),
                        'people' => People::from($spoken, $members),
                        'topics' => $rows->where('htype', HansardType::MinorHeading->value)->map(fn (Hansard $topic): array => [
                            'title' => StoredText::plain((string) ($headings[$topic->epobject_id] ?? '')),
                            'url' => $house->topicUrl($day, $topic),
                        ])->values()->all(),
                    ];
                })
                ->values()
                ->all();
            $sat[] = ['house' => $house, 'url' => $house->dayUrl($day), 'proceedings' => $proceedings];
            $speeches = $speeches->merge($items->where('htype', HansardType::Speech->value));
        }

        return [
            'date' => $day,
            'sat' => array_values(array_filter($houses, fn (DebatesHouse $house): bool => $sitting->has($house->major))),
            'houses' => $sat,
            'people' => People::from($speeches, $members),
            'speeches' => $speeches->count(),
        ];
    }
}
