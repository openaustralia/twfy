<?php

namespace OpenAustralia\TWFY\Console;

use OpenAustralia\TWFY\Enums\State;
use OpenAustralia\TWFY\VicImport\VicDay;
use OpenAustralia\TWFY\VicImport\VicDayLoader;
use OpenAustralia\TWFY\XmlImport\HansardRowWriter;

/**
 * Loads Parliament of Victoria Hansard saved by the parser's fetch-vic.rb into the database.
 */
class LoadVicCommand extends LoadStateDaysCommand
{
    use HoldsHansardLoadLock;

    protected const PARTS = 'pages';

    protected $description = 'Loads Victorian Hansard saved by fetch-vic.rb into the database';

    /**
     * {@inheritdoc}
     */
    protected function state(): State
    {
        return State::Victoria;
    }

    /**
     * {@inheritdoc}
     */
    protected function day(string $directory): VicDay
    {
        return VicDay::fromDirectory($directory);
    }

    /**
     * {@inheritdoc}
     */
    protected function loader(HansardRowWriter $writer): VicDayLoader
    {
        return new VicDayLoader($writer);
    }
}
