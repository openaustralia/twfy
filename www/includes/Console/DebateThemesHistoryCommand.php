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

    use ThemeCommandInput;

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
        $houses = $this->chosenHouses();
        if ($houses === null) {
            return self::FAILURE;
        }
        $from = $this->monthOption($this->option('from'));
        $to = $this->monthOption($this->option('to'), Carbon::today()->startOfMonth()->subMonth());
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
        $kept = $days->calculateMissing($major, $from, $to, function (Carbon $day, int $count) use ($name): void {
            $this->components->twoColumnDetail($name . ' ' . $day->toDateString(), "$count phrases");
        });
        $this->line("  $kept days already had phrases.");
    }

}
