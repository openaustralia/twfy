<?php

namespace OpenAustralia\TWFY\XmlImport;

use Symfony\Component\Console\Helper\ProgressBar;
use Symfony\Component\Console\Output\StreamOutput;

/**
 * Where the importer prints progress. Standard output by default, so tests can read it from a buffer.
 *
 * On a terminal the days loaded show as a progress bar, with messages and errors printed above it. Elsewhere, such as
 * under cron, each day gets its own line.
 */
class Messages {

    private ?ProgressBar $bar = null;

    /**
     * Creates the printer.
     *
     * @param bool $cronquiet
     *   True to leave out the routine messages that --cronquiet silences.
     * @param callable(string): void|null $write
     *   Where text goes. Defaults to standard output.
     */
    public function __construct(private readonly bool $cronquiet, private $write = null) {
    }

    /**
     * Prints a message that is always shown.
     */
    public function say(string $text): void {
        if ($this->write !== null) {
            ($this->write)($text);
            return;
        }
        $this->bar?->clear();
        echo $text;
        $this->bar?->display();
    }

    /**
     * Prints a routine message, unless --cronquiet is on.
     */
    public function info(string $text): void {
        if (!$this->cronquiet) {
            $this->say($text);
        }
    }

    /**
     * Prints an error to standard error, above the progress bar.
     */
    public function error(string $text): void {
        $this->bar?->clear();
        fwrite(STDERR, $text);
        $this->bar?->display();
    }

    /**
     * Starts the progress bar for this many days, when printing to a terminal.
     */
    public function startDays(int $total): void {
        if ($total === 0 || $this->write !== null || $this->cronquiet || !stream_isatty(STDOUT)) {
            return;
        }
        $this->bar = new ProgressBar(new StreamOutput(STDOUT), $total);
        $this->bar->setFormat(' %current%/%max% [%bar%] %percent:3s%% %elapsed:6s%/%estimated:-6s% %message%');
        $this->bar->setMessage('');
        $this->bar->start();
    }

    /**
     * Says which day is loading: on the progress bar, or as a line of its own.
     */
    public function day(string $house, string $date): void {
        if ($this->bar === null) {
            $this->info("db loading  $date\n");
            return;
        }
        if ($this->bar->getMessage() !== '') {
            // The day before has finished.
            $this->bar->advance();
        }
        $this->bar->setMessage("$house $date");
        $this->bar->display();
    }

    /**
     * Ends the progress bar, leaving it on screen.
     */
    public function finishDays(): void {
        if ($this->bar === null) {
            return;
        }
        $this->bar->finish();
        echo "\n";
        $this->bar = null;
    }

}
