<?php

namespace OpenAustralia\TWFY\Console;

use OpenAustralia\TWFY\Enums\State;
use OpenAustralia\TWFY\Parliament\StateChamber;
use OpenAustralia\TWFY\States\PdfDay;
use OpenAustralia\TWFY\States\PdfDayLoader;
use OpenAustralia\TWFY\XmlImport\HansardRowWriter;
use Symfony\Component\Finder\Finder;

/**
 * Loads the sitting days the parser read from a one-house parliament's Hansard PDFs into the database.
 */
abstract class LoadPdfDaysCommand extends LoadStateDaysCommand
{
    /**
     * The chamber whose days the command loads.
     */
    abstract protected function chamber(): StateChamber;

    /**
     * Describes the command by the chamber's state.
     */
    public function __construct()
    {
        $this->description = "Loads the {$this->state()->title()} Hansard the parser saved from its PDFs into the database";
        parent::__construct();
    }

    /**
     * {@inheritdoc}
     */
    protected function state(): State
    {
        return $this->chamber()->state();
    }

    /**
     * {@inheritdoc}
     */
    protected function day(string $directory): PdfDay
    {
        return PdfDay::fromDirectory($directory, $this->chamber());
    }

    /**
     * {@inheritdoc}
     */
    protected function loader(HansardRowWriter $writer): PdfDayLoader
    {
        return new PdfDayLoader($writer, $this->chamber());
    }

    /**
     * Leaves out the folders the parser is still writing or replacing.
     */
    protected function files(string $path): Finder
    {
        return parent::files($path)->notPath('{[.](?:tmp|old)/}');
    }
}
