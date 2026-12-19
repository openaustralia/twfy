<?php

namespace OpenAustralia\TWFY\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use OpenAustralia\TWFY\Themes\MonthlyThemes;
use OpenAustralia\TWFY\Themes\PhraseHistory;
use OpenAustralia\TWFY\Themes\SittingDayPhrases;

/**
 * Works out the key phrases of every sitting day and the themes of every month, for all of each house's history.
 */
class DebateThemesHistoryCommand extends Command {

    protected $signature = 'debates:themes-history
        {--from= : The first month (YYYY-MM), by default the first with a year of sittings before it}
        {--to= : The last month (YYYY-MM), by default last month}
        {--house=* : Only these houses, such as "representatives" or "senate"}';

    protected $description = "Saves the phrases of every sitting day and the themes of every month of each federal house's debates";

    /**
     * Works out every sitting day not done yet, from the house's first to the last month, then each month's themes.
     *
     * Days already saved are kept, so an interrupted run carries on where it stopped. Months are always redone.
     */
    public function handle(SittingDayPhrases $days, MonthlyThemes $themes): int {
        $houses = Houses::chosen($this->option('house'));
        if ($houses === []) {
            $this->components->error('No house is called ' . implode(' or ', $this->option('house')) . '.');
            return self::FAILURE;
        }
        $from = $this->month($this->option('from'));
        $to = $this->month($this->option('to'), Carbon::today()->startOfMonth()->subMonth());
        if ($from === false || $to === false) {
            $this->components->error('Give the months as YYYY-MM.');
            return self::FAILURE;
        }

        foreach ($houses as $house) {
            $first = $days->firstSittingDay($house->major);
            if ($first === null) {
                $this->components->warn($house->name . ' has no sitting days.');
                continue;
            }
            $start = $from ?? $first->copy()->startOfMonth()->addMonths(PhraseHistory::MONTHS);
            if ($start->greaterThan($to)) {
                $this->components->warn($house->name . ': no month from ' . $start->format('Y-m') . ' to ' . $to->format('Y-m') . '.');
                continue;
            }

            $this->components->info($house->name . ', phrases from ' . $first->toDateString() . ' to ' . $to->format('Y-m'));
            $this->phrases($days, $house->major, $house->name, $first, $to->copy()->endOfMonth());

            $this->components->info($house->name . ', themes from ' . $start->format('Y-m') . ' to ' . $to->format('Y-m'));
            for ($month = $start->copy(); $month->lessThanOrEqualTo($to); $month->addMonth()) {
                $found = $themes->calculate($house->major, $month);
                $this->components->twoColumnDetail($house->name . ' ' . $month->format('F Y'), $found === [] ? 'the house did not sit' : count($found) . ' themes');
            }
        }
        return self::SUCCESS;
    }

    /**
     * Works out the phrases of each sitting day in the range that has none saved, saying each day as it is done.
     */
    private function phrases(SittingDayPhrases $days, int $major, string $name, Carbon $from, Carbon $to): void {
        $kept = 0;
        foreach ($days->sittingDays($major, $from, $to) as $day) {
            if ($days->calculated($major, $day)) {
                $kept++;
                continue;
            }
            $this->components->twoColumnDetail($name . ' ' . $day->toDateString(), $days->calculate($major, $day) . ' phrases');
        }
        $this->line("  $kept days already had phrases.");
    }

    /**
     * The first day of the month given, the default when none is given, or false when it can't be read.
     */
    private function month(?string $option, ?Carbon $default = null): Carbon|false|null {
        if ($option === null) {
            return $default;
        }
        if (preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $option) !== 1) {
            return false;
        }
        return Carbon::createFromFormat('Y-m-d', $option . '-01')->startOfDay();
    }

}
