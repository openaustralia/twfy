<?php

namespace OpenAustralia\TWFY\Console;

use Illuminate\Console\Command;
use OpenAustralia\TWFY\Models\Hansard;
use OpenAustralia\TWFY\Parliament\StateChamber;
use OpenAustralia\TWFY\States\PdfDay;
use OpenAustralia\TWFY\States\PdfDayLoader;
use OpenAustralia\TWFY\XmlImport\HansardRowWriter;
use OpenAustralia\TWFY\XmlImport\Messages;
use Symfony\Component\Finder\Finder;

/**
 * Loads the sitting days the parser read from a one-house parliament's Hansard PDFs into the database, as
 * hansard:load-<state>.
 */
abstract class LoadPdfDaysCommand extends Command
{
    /**
     * The chamber whose days the command loads.
     */
    abstract protected function chamber(): StateChamber;

    /**
     * Names the command after the chamber's state.
     */
    public function __construct()
    {
        $state = $this->chamber()->state();
        $this->signature = "hansard:load-{$state->value}
            {paths* : A saved day folder under orig/, or any folder that holds some}
            {--from= : Only load days on or after this date (YYYY-MM-DD)}
            {--to= : Only load days on or before this date (YYYY-MM-DD)}";
        $this->description = "Loads the {$state->title()} Hansard the parser saved from its PDFs into the database";
        parent::__construct();
    }

    /**
     * Loads each day, oldest first. A day that fails is rolled back and reported, and the rest still load.
     */
    public function handle(): int
    {
        $loader = new PdfDayLoader(new HansardRowWriter(new Messages(false), ! $this->output->isVerbose()), $this->chamber());
        $failed = 0;
        $days = $this->days($this->argument('paths'), $failed);
        if ($days === [] && $failed === 0) {
            $this->components->error('No saved days found.');

            return self::FAILURE;
        }

        $connection = Hansard::query()->getConnection();
        foreach ($days as $directory => $day) {
            $label = $day->label();
            try {
                $result = $connection->transaction(fn (): array => $loader->load($directory));
            } catch (\Throwable $e) {
                $failed++;
                $this->components->error($label.': '.$e->getMessage());

                continue;
            }
            $this->components->twoColumnDetail($label, $this->summary($result));
        }

        return $failed > 0 ? self::FAILURE : self::SUCCESS;
    }

    /**
     * What a load did, in a line.
     *
     * @param  array{items: int, members: int, removed: int, unlisted: array<int, string>}  $result
     *                                                                                               What the loader returned.
     */
    private function summary(array $result): string
    {
        return implode(', ', array_filter([
            "{$result['items']} items",
            "{$result['members']} members",
            $result['unlisted'] !== [] ? count($result['unlisted']).' not in the members files ('.$this->listUnlisted($result['unlisted']).')' : '',
            $result['removed'] > 0 ? "{$result['removed']} old items removed" : '',
        ]));
    }

    /**
     * The speakers missing from the members files, each as the state's id with the name the Hansard printed.
     *
     * @param  array<int, string>  $unlisted
     *                                        The names, by member number.
     */
    private function listUnlisted(array $unlisted): string
    {
        return implode(', ', array_map(fn (int $id, string $name): string => "$id $name", array_keys($unlisted), $unlisted));
    }

    /**
     * The saved days under the given paths in the date range, oldest first.
     *
     * @param  list<string>  $paths
     *                               Day folders, or folders holding them.
     * @param  int  $failed
     *                       Counts the folders whose details could not be read, which are reported and left out.
     * @return array<string, PdfDay>
     *                               Each day's folder and its details.
     */
    private function days(array $paths, int &$failed): array
    {
        $days = [];
        foreach (array_filter($paths, 'is_dir') as $path) {
            foreach (Finder::create()->files()->notPath('{[.](?:tmp|old)/}')->name('event.json')->in($path) as $file) {
                if ($this->isOtherState($file->getPathname())) {
                    continue;
                }
                try {
                    $day = PdfDay::fromDirectory($file->getPath(), $this->chamber());
                } catch (\Throwable $e) {
                    $failed++;
                    $this->components->error($file->getPath().': '.$e->getMessage());

                    continue;
                }
                if ($this->inRange($day->date)) {
                    $days[$file->getPath()] = $day;
                }
            }
        }
        uasort($days, fn (PdfDay $a, PdfDay $b): int => $a->date <=> $b->date);

        return $days;
    }

    /**
     * Whether a saved file belongs to another state, whose days can sit in the same orig folder under their own house
     * folders.
     */
    private function isOtherState(string $path): bool
    {
        return preg_match('{/([a-z]+)_\w+_debates/}', $path, $house) === 1 && $house[1] !== $this->chamber()->state()->value;
    }

    /**
     * Whether a date is within the --from and --to options, each of which can be left out.
     */
    private function inRange(string $date): bool
    {
        $from = (string) $this->option('from');
        $to = (string) $this->option('to');

        return ($from === '' || $date >= $from) && ($to === '' || $date <= $to);
    }
}
