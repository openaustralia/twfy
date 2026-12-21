<?php

namespace OpenAustralia\TWFY\Console;

use OpenAustralia\TWFY\ActImport\ActChamber;
use OpenAustralia\TWFY\Parliament\StateChamber;

/**
 * Loads ACT Legislative Assembly Hansard saved by the parser's fetch-act.rb into the database, as hansard:load-act.
 */
class LoadActCommand extends LoadPdfDaysCommand {

    /**
     * {@inheritdoc}
     */
    protected function chamber(): StateChamber {
        return ActChamber::LegislativeAssembly;
    }

}
