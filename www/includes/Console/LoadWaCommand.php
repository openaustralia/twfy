<?php

namespace OpenAustralia\TWFY\Console;

use OpenAustralia\TWFY\Enums\State;
use OpenAustralia\TWFY\WaImport\WaDay;
use OpenAustralia\TWFY\WaImport\WaDayLoader;
use OpenAustralia\TWFY\XmlImport\HansardRowWriter;

/**
 * Loads Parliament of Western Australia Hansard saved by the parser's fetch-wa.rb into the database.
 */
class LoadWaCommand extends LoadStateDaysCommand
{
    protected $description = 'Loads Western Australian Hansard saved by fetch-wa.rb into the database';

    /**
     * {@inheritdoc}
     */
    protected function state(): State
    {
        return State::WesternAustralia;
    }

    /**
     * {@inheritdoc}
     */
    protected function day(string $directory): WaDay
    {
        return WaDay::fromDirectory($directory);
    }

    /**
     * {@inheritdoc}
     */
    protected function loader(HansardRowWriter $writer): WaDayLoader
    {
        return new WaDayLoader($writer);
    }
}
