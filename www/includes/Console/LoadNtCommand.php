<?php

namespace OpenAustralia\TWFY\Console;

use OpenAustralia\TWFY\NtImport\NtChamber;
use OpenAustralia\TWFY\Parliament\StateChamber;

/**
 * Loads Northern Territory Legislative Assembly Hansard saved by the parser's parse-nt.rb into the database, as
 * hansard:load-nt.
 */
class LoadNtCommand extends LoadPdfDaysCommand {

    /**
     * {@inheritdoc}
     */
    protected function chamber(): StateChamber {
        return NtChamber::LegislativeAssembly;
    }

}
