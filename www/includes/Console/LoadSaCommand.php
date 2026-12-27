<?php

namespace OpenAustralia\TWFY\Console;

use Illuminate\Console\Command;
use OpenAustralia\TWFY\Models\Hansard;
use OpenAustralia\TWFY\SaImport\SaDay;
use OpenAustralia\TWFY\SaImport\SaDayLoader;
use OpenAustralia\TWFY\XmlImport\HansardRowWriter;
use OpenAustralia\TWFY\XmlImport\Messages;
use Symfony\Component\Finder\Finder;

/**
 * Loads Parliament of South Australia Hansard saved by the parser's fetch-sa.rb into the database.
 */
class LoadSaCommand extends Command
{
    use HoldsHansardLoadLock;

    protected $signature = 'hansard:load-sa
        {paths* : A saved day folder under orig/, or any folder that holds some}
        {--from= : Only load days on or after this date (YYYY-MM-DD)}
        {--to= : Only load days on or before this date (YYYY-MM-DD)}';

    protected $description = 'Loads South Australian Hansard saved by fetch-sa.rb into the database';

    /**
     * Loads each day, oldest first. A day that fails is rolled back and reported, and the rest still load.
     */
    public function load(): int
    {
        $loader = new SaDayLoader(new HansardRowWriter(new Messages(false), ! $this->output->isVerbose()));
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
     * @param  array{items: int, members: int, missing: int, removed: int, unlisted: array<int, string>}  $result
     *                                                                                                             What the loader returned.
     */
    private function summary(array $result): string
    {
        return implode(', ', array_filter([
            "{$result['items']} items",
            "{$result['members']} members",
            $result['unlisted'] !== [] ? count($result['unlisted']).' not in the members files ('.$this->listUnlisted($result['unlisted']).')' : '',
            $result['missing'] > 0 ? "{$result['missing']} subjects were not saved" : '',
            $result['removed'] > 0 ? "{$result['removed']} old items removed" : '',
        ]));
    }

    /**
     * The speakers missing from the members files, each as their member number with the name the Hansard printed.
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
     * @return array<string, SaDay>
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
                    $day = SaDay::fromDirectory($file->getPath());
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
        uasort($days, fn (SaDay $a, SaDay $b): int => [$a->date, $a->chamber->value] <=> [$b->date, $b->chamber->value]);

        return $days;
    }

    /**
     * Whether a saved file is another state's, as other states' days can sit in the same orig folder, under their own
     * house folders.
     */
    private function isOtherState(string $path): bool
    {
        return preg_match('{/([a-z]+)_\w+_debates/}', $path, $house) === 1 && $house[1] !== 'sa';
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
