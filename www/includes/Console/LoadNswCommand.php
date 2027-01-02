<?php

namespace OpenAustralia\TWFY\Console;

use OpenAustralia\TWFY\Enums\State;
use OpenAustralia\TWFY\NswImport\NswDay;
use OpenAustralia\TWFY\NswImport\NswDayLoader;
use OpenAustralia\TWFY\XmlImport\HansardRowWriter;

/**
 * Loads NSW Hansard saved by the parser's fetch-nsw.rb into the database.
 */
class LoadNswCommand extends LoadStateDaysCommand
{
    use HoldsHansardLoadLock;

    protected const PARTS = 'topics';

    protected $description = 'Loads NSW Hansard saved by fetch-nsw.rb into the database';

    /**
     * {@inheritdoc}
     */
    protected function state(): State
    {
        return State::NewSouthWales;
    }

    /**
     * {@inheritdoc}
     */
    protected function day(string $directory): NswDay
    {
        return NswDay::fromDirectory($directory);
    }

    /**
     * {@inheritdoc}
     */
    protected function loader(HansardRowWriter $writer): NswDayLoader
    {
        return new NswDayLoader($writer);
    }
}
