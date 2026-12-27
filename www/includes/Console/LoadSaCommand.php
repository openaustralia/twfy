<?php

namespace OpenAustralia\TWFY\Console;

use OpenAustralia\TWFY\Enums\State;
use OpenAustralia\TWFY\SaImport\SaDay;
use OpenAustralia\TWFY\SaImport\SaDayLoader;
use OpenAustralia\TWFY\XmlImport\HansardRowWriter;

/**
 * Loads Parliament of South Australia Hansard saved by the parser's fetch-sa.rb into the database.
 */
class LoadSaCommand extends LoadStateDaysCommand
{
    use HoldsHansardLoadLock;

    protected const PARTS = 'subjects';

    protected $description = 'Loads South Australian Hansard saved by fetch-sa.rb into the database';

    /**
     * {@inheritdoc}
     */
    protected function state(): State
    {
        return State::SouthAustralia;
    }

    /**
     * {@inheritdoc}
     */
    protected function day(string $directory): SaDay
    {
        return SaDay::fromDirectory($directory);
    }

    /**
     * {@inheritdoc}
     */
    protected function loader(HansardRowWriter $writer): SaDayLoader
    {
        return new SaDayLoader($writer);
    }
}
