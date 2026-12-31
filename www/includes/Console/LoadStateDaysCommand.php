<?php

namespace OpenAustralia\TWFY\Console;

use Illuminate\Console\Command;
use OpenAustralia\TWFY\Enums\State;
use OpenAustralia\TWFY\XmlImport\HansardRowWriter;
use OpenAustralia\TWFY\XmlImport\Messages;
use Symfony\Component\Finder\Finder;

/**
 * Loads a state's sitting days saved by the parser into the database, as hansard:load-<state>.
 */
abstract class LoadStateDaysCommand extends Command
{
    use RecordsImportErrors;

    /**
     * What the summary calls the parts of a day that were not saved.
     */
    protected const PARTS = 'parts';

    /**
     * The state whose days the command loads.
     */
    abstract protected function state(): State;

    /**
     * Reads a saved day's details.
     *
     * @return object
     *                The day, with its date, chamber and label().
     */
    abstract protected function day(string $directory): object;

    /**
     * Makes what loads the days.
     *
     * @return object
     *                The loader, whose load() takes a day's folder and returns what it did.
     */
    abstract protected function loader(HansardRowWriter $writer): object;

    /**
     * Names the command after its state.
     */
    public function __construct()
    {
        $this->signature = "hansard:load-{$this->state()->value}
            {paths* : A saved day folder under orig/, or any folder that holds some}
            {--from= : Only load days on or after this date (YYYY-MM-DD)}
            {--to= : Only load days on or before this date (YYYY-MM-DD)}";
        parent::__construct();
    }

    /**
     * Runs the load. A command that uses HoldsHansardLoadLock runs it inside the lock instead.
     */
    public function handle(): int
    {
        return $this->load();
    }

    /**
     * Loads each day, oldest first. A day that fails is rolled back and reported, and the rest still load.
     */
    public function load(): int
    {
        $loader = $this->loader(new HansardRowWriter(new Messages(false), ! $this->output->isVerbose()));
        $failed = 0;
        $days = $this->days($this->argument('paths'), $failed);
        if ($days === [] && $failed === 0) {
            $this->components->error('No saved days found.');

            return self::FAILURE;
        }

        foreach ($days as $directory => $day) {
            $label = $day->label();
            $this->line("Loading {$label}");
            $result = $this->loadDay($day->chamber, $day->date, $label, fn (): array => $loader->load($directory));
            if ($result === null) {
                $failed++;

                continue;
            }
            $this->components->twoColumnDetail($label, $this->summary($result));
        }

        return $failed > 0 ? self::FAILURE : self::SUCCESS;
    }

    /**
     * What a load did, in a line.
     *
     * @param  array{items: int, members: int, removed: int, missing?: int, unlisted?: array<int, string>, unmatched?: list<string>}  $result
     *                                                                                                                                         What the loader returned.
     */
    private function summary(array $result): string
    {
        $unlisted = self::speakers($result['unlisted'] ?? []);
        $unmatched = $result['unmatched'] ?? [];
        $missing = $result['missing'] ?? 0;

        return implode(', ', array_filter([
            "{$result['items']} items",
            "{$result['members']} members",
            $unlisted === [] ? '' : count($unlisted).' not in the members files ('.implode(', ', $unlisted).')',
            $unmatched === [] ? '' : count($unmatched).' not matched to a member in the files ('.implode(', ', $unmatched).')',
            $missing > 0 ? "$missing ".static::PARTS.' were not saved' : '',
            $result['removed'] > 0 ? "{$result['removed']} old items removed" : '',
        ]));
    }

    /**
     * The saved days under the given paths in the date range, oldest first.
     *
     * @param  list<string>  $paths
     *                               Day folders, or folders holding them.
     * @param  int  $failed
     *                       Counts the folders whose details could not be read, which are reported and left out.
     * @return array<string, object>
     *                               Each day's folder and its details.
     */
    private function days(array $paths, int &$failed): array
    {
        $days = [];
        foreach (array_filter($paths, 'is_dir') as $path) {
            foreach ($this->files($path) as $file) {
                if ($this->isOtherState($file->getPathname())) {
                    continue;
                }
                try {
                    $day = $this->day($file->getPath());
                } catch (\Throwable $e) {
                    $failed++;
                    $this->components->error($file->getPath().': '.$e->getMessage());
                    // Its folder is named for its date, so a load of other dates leaves its errors alone.
                    if ($this->inRange(basename($file->getPath()))) {
                        $this->recordUnreadable($file->getPath(), $e);
                    }

                    continue;
                }
                if ($this->inRange($day->date)) {
                    $days[$file->getPath()] = $day;
                }
            }
        }
        uasort($days, fn (object $a, object $b): int => [$a->date, $a->chamber->major()] <=> [$b->date, $b->chamber->major()]);

        return $days;
    }

    /**
     * The details file of each saved day under a path.
     */
    protected function files(string $path): Finder
    {
        return Finder::create()->files()->name('event.json')->in($path);
    }

    /**
     * Whether a saved file belongs to another state, whose days can sit in the same orig folder under their own house
     * folders.
     */
    private function isOtherState(string $path): bool
    {
        return preg_match('{/([a-z]+)_\w+_debates/}', $path, $house) === 1 && $house[1] !== $this->state()->value;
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
