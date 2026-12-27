<?php

namespace OpenAustralia\TWFY\Console;

use Illuminate\Console\Command;
use OpenAustralia\TWFY\Models\Hansard;
use OpenAustralia\TWFY\WaImport\WaDay;
use OpenAustralia\TWFY\WaImport\WaDayLoader;
use OpenAustralia\TWFY\XmlImport\HansardRowWriter;
use OpenAustralia\TWFY\XmlImport\Messages;
use Symfony\Component\Finder\Finder;

/**
 * Loads Parliament of Western Australia Hansard saved by the parser's fetch-wa.rb into the database.
 */
class LoadWaCommand extends Command
{
    protected $signature = 'hansard:load-wa
        {paths* : A saved day folder under orig/, or any folder that holds some}
        {--from= : Only load days on or after this date (YYYY-MM-DD)}
        {--to= : Only load days on or before this date (YYYY-MM-DD)}';

    protected $description = 'Loads Western Australian Hansard saved by fetch-wa.rb into the database';

    /**
     * Loads each day, oldest first. A day that fails is rolled back and reported, and the rest still load.
     */
    public function handle(): int
    {
        $loader = new WaDayLoader(new HansardRowWriter(new Messages(false), ! $this->output->isVerbose()));
        $failed = 0;
        $days = $this->days($this->argument('paths'), $failed);
        if ($days === [] && $failed === 0) {
            $this->components->error('No saved days found.');

            return self::FAILURE;
        }

        $connection = Hansard::query()->getConnection();
        foreach ($days as $directory => $day) {
            $label = $day->label();
            $this->line("Loading {$label}");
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
     * @param  array{items: int, members: int, removed: int, unmatched: list<string>}  $result
     *                                                                                          What the loader returned.
     */
    private function summary(array $result): string
    {
        return implode(', ', array_filter([
            "{$result['items']} items",
            "{$result['members']} members",
            $result['unmatched'] !== [] ? count($result['unmatched']).' not matched to a member in the files ('.implode(', ', $result['unmatched']).')' : '',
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
     * @return array<string, WaDay>
     *                              Each day's folder and its details.
     */
    private function days(array $paths, int &$failed): array
    {
        $days = [];
        foreach (array_filter($paths, 'is_dir') as $path) {
            foreach (Finder::create()->files()->name('event.json')->in($path) as $file) {
                if ($this->isOtherState($file->getPathname())) {
                    continue;
                }
                try {
                    $day = WaDay::fromDirectory($file->getPath());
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
        uasort($days, fn (WaDay $a, WaDay $b): int => [$a->date, $a->chamber->value] <=> [$b->date, $b->chamber->value]);

        return $days;
    }

    /**
     * Whether a saved file is another state's, as other states' days can sit in the same orig folder, under their own
     * house folders.
     */
    private function isOtherState(string $path): bool
    {
        return preg_match('{/([a-z]+)_\w+_debates/}', $path, $house) === 1 && $house[1] !== 'wa';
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
