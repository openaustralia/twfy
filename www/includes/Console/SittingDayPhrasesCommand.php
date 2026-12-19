<?php

namespace OpenAustralia\TWFY\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use OpenAustralia\TWFY\Themes\SittingDayPhrases;

/**
 * Works out and saves the key phrases of each federal house's sitting days, with TextRank.
 */
class SittingDayPhrasesCommand extends Command {

    /**
     * How many days back it looks by default, so days loaded late or replaced by the final Hansard are redone.
     */
    private const RECENT_DAYS = 14;

    protected $signature = 'debates:day-phrases
        {--from= : The first day (YYYY-MM-DD), by default two weeks ago}
        {--to= : The last day (YYYY-MM-DD), by default today}
        {--house=* : Only these houses, such as "representatives" or "senate"}';

    protected $description = 'Saves the key phrases of each sitting day of the federal houses, found with TextRank';

    /**
     * Works out each sitting day in the range, for each house.
     */
    public function handle(SittingDayPhrases $phrases): int {
        $houses = Houses::chosen($this->option('house'));
        if ($houses === []) {
            $this->components->error('No house is called ' . implode(' or ', $this->option('house')) . '.');
            return self::FAILURE;
        }
        $to = $this->option('to') ? Carbon::parse($this->option('to')) : Carbon::today();
        $from = $this->option('from') ? Carbon::parse($this->option('from')) : $to->copy()->subDays(self::RECENT_DAYS);

        foreach ($houses as $house) {
            foreach ($phrases->sittingDays($house->major, $from, $to) as $day) {
                $count = $phrases->calculate($house->major, $day);
                $this->components->twoColumnDetail($house->name . ' ' . $day->toDateString(), "$count phrases");
            }
        }
        return self::SUCCESS;
    }

}
