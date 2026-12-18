<?php

namespace OpenAustralia\TWFY\Search;

/**
 * How many items a search matches in each third of a year, which Xapian counts from the day it keeps in value 2.
 *
 * Parliaments rarely sit in December or January, so a month at a time would dip every summer.
 */
final class UseOverTime {

    /**
     * The first year counted, as only a few NSW days are loaded from before it.
     */
    public const FIRST_YEAR = 2010;

    /**
     * Counts a search's matches in four-month periods since FIRST_YEAR, from the first with a match to the last.
     *
     * @param \XapianDatabase $database
     *   The index searched.
     * @param \XapianQuery $query
     *   The search, with its houses.
     *
     * @return array<string, int>
     *   The number of items matched, oldest first, keyed by year and period: "2024-1" is January to April, "2024-2" May
     *   to August and "2024-3" September to December.
     */
    public static function count(\XapianDatabase $database, \XapianQuery $query): array {
        $enquire = new \XapianEnquire($database);
        $enquire->set_query($query);
        $days = new \XapianValueCountMatchSpy(2);
        $enquire->add_matchspy($days);
        $enquire->get_mset(0, 0, $database->get_doccount());

        $periods = [];
        for ($day = $days->values_begin(); !$day->equals($days->values_end()); $day->next()) {
            if ((int) substr($day->get_term(), 0, 4) < self::FIRST_YEAR) {
                continue;
            }
            $index = self::index($day->get_term());
            $periods[$index] = ($periods[$index] ?? 0) + $day->get_termfreq();
        }
        if ($periods === []) {
            return [];
        }
        $all = [];
        foreach (range(min(array_keys($periods)), max(array_keys($periods))) as $index) {
            $all[intdiv($index, 3) . '-' . ($index % 3 + 1)] = $periods[$index] ?? 0;
        }
        return $all;
    }

    /**
     * Numbers a day's four-month period, counting three to a year.
     */
    private static function index(string $day): int {
        return (int) substr($day, 0, 4) * 3 + intdiv((int) substr($day, 5, 2) - 1, 4);
    }

}
