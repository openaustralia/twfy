<?php

namespace OpenAustralia\TWFY\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use OpenAustralia\TWFY\Themes\MonthlyThemes;
use OpenAustralia\TWFY\Themes\PhraseHistory;
use OpenAustralia\TWFY\Themes\SittingDayPhrases;

/**
 * Works out and saves the themes of a month of each federal house's debates.
 */
class DebateThemesCommand extends Command {

    protected $signature = 'debates:themes
        {--month= : The month (YYYY-MM), by default last month}
        {--house=* : Only these houses, such as "representatives" or "senate"}';

    protected $description = "Saves the ten themes of a month of each federal house's debates";

    /**
     * Works out any of the month's sitting days not done yet, then the month's themes, for each house.
     *
     * A house is refused, and its saved themes kept, until every sitting day in the twelve months before has phrases.
     */
    public function handle(SittingDayPhrases $days, MonthlyThemes $themes): int {
        $houses = Houses::chosen($this->option('house'));
        if ($houses === []) {
            $this->components->error('No house is called ' . implode(' or ', $this->option('house')) . '.');
            return self::FAILURE;
        }
        $month = $this->month();
        if ($month === null) {
            $this->components->error('Give the month as YYYY-MM.');
            return self::FAILURE;
        }

        $result = self::SUCCESS;
        foreach ($houses as $house) {
            $this->components->info($house->name . ', ' . $month->format('F Y'));
            if (!$this->historyReady($days, $house->major, $house->key, $month)) {
                $result = self::FAILURE;
                continue;
            }
            foreach ($days->sittingDays($house->major, $month, $month->copy()->endOfMonth()) as $day) {
                if (!$days->calculated($house->major, $day)) {
                    $days->calculate($house->major, $day);
                }
            }
            $found = $themes->calculate($house->major, $month);
            if ($found === []) {
                $this->line('  No themes: the house did not sit.');
            }
            foreach ($found as $theme) {
                $this->components->twoColumnDetail("{$theme->rank}. {$theme->label}", "{$theme->sitting_days} days");
            }
        }
        return $result;
    }

    /**
     * Whether every sitting day in the twelve months before the month has phrases, saying what to run when not.
     */
    private function historyReady(SittingDayPhrases $days, int $major, string $key, Carbon $month): bool {
        $from = $month->copy()->subMonths(PhraseHistory::MONTHS);
        $to = $month->copy()->subDay();
        $sat = $days->sittingDays($major, $from, $to);
        if ($sat === []) {
            $this->components->error("No themes: the house has no sitting days from {$from->toDateString()} to {$to->toDateString()} to compare the month with.");
            return false;
        }
        $missing = array_filter($sat, fn (Carbon $day): bool => !$days->calculated($major, $day));
        if ($missing === []) {
            return true;
        }
        $this->components->error(sprintf(
          'No themes: %d of the %d sitting days in the 12 months before have no phrases, so common phrases would look like themes. Run this first:',
          count($missing),
          count($sat),
        ));
        $this->line("  php artisan debates:day-phrases --from={$from->toDateString()} --to={$to->toDateString()} --house=$key");
        return false;
    }

    /**
     * The first day of the month asked for, or of last month, or null when the month can't be read.
     */
    private function month(): ?Carbon {
        $option = $this->option('month');
        if ($option === null) {
            return Carbon::today()->startOfMonth()->subMonth();
        }
        if (preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $option) !== 1) {
            return null;
        }
        return Carbon::createFromFormat('Y-m-d', $option . '-01')->startOfDay();
    }

}
