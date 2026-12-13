<?php

namespace OpenAustralia\TWFY\Console;

use Illuminate\Console\Command;
use OpenAustralia\TWFY\Models\Hansard;
use OpenAustralia\TWFY\NtImport\NtDay;
use OpenAustralia\TWFY\NtImport\NtDayLoader;
use OpenAustralia\TWFY\XmlImport\HansardRowWriter;
use OpenAustralia\TWFY\XmlImport\Messages;
use Symfony\Component\Finder\Finder;

/**
 * Loads Northern Territory Legislative Assembly Hansard saved by the parser's parse-nt.rb into the database.
 */
class LoadNtCommand extends Command {

    protected $signature = 'hansard:load-nt
        {paths* : A saved day folder under orig/, or any folder that holds some}
        {--from= : Only load days on or after this date (YYYY-MM-DD)}
        {--to= : Only load days on or before this date (YYYY-MM-DD)}';

    protected $description = 'Loads Northern Territory Hansard saved by parse-nt.rb into the database';

    /**
     * Loads each day, oldest first. A day that fails is rolled back and reported, and the rest still load.
     */
    public function handle(): int {
        $loader = new NtDayLoader(new HansardRowWriter(new Messages(false), !$this->output->isVerbose()));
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
                $this->components->error($label . ': ' . $e->getMessage());
                continue;
            }
            $this->components->twoColumnDetail($label, $this->summary($result));
        }
        return $failed > 0 ? self::FAILURE : self::SUCCESS;
    }

    /**
     * What a load did, in a line.
     *
     * @param array{items: int, members: int, removed: int, unlisted: array<int, string>} $result
     *   What the loader returned.
     */
    private function summary(array $result): string {
        return implode(', ', array_filter([
            "{$result['items']} items",
            "{$result['members']} members",
            $result['unlisted'] !== [] ? count($result['unlisted']) . ' not in the members files (' . $this->listUnlisted($result['unlisted']) . ')' : '',
            $result['removed'] > 0 ? "{$result['removed']} old items removed" : '',
        ]));
    }

    /**
     * The speakers missing from the members files, each as their nt id with the name the Hansard printed.
     *
     * @param array<int, string> $unlisted
     *   The names, by member number.
     */
    private function listUnlisted(array $unlisted): string {
        return implode(', ', array_map(fn (int $id, string $name): string => "$id $name", array_keys($unlisted), $unlisted));
    }

    /**
     * The saved days under the given paths in the date range, oldest first.
     *
     * @param list<string> $paths
     *   Day folders, or folders holding them.
     * @param int $failed
     *   Counts the folders whose details could not be read, which are reported and left out.
     *
     * @return array<string, \OpenAustralia\TWFY\NtImport\NtDay>
     *   Each day's folder and its details.
     */
    private function days(array $paths, int &$failed): array {
        $from = (string) $this->option('from');
        $to = (string) $this->option('to');
        $days = [];
        foreach (array_filter($paths, 'is_dir') as $path) {
            foreach (Finder::create()->files()->name('event.json')->in($path) as $file) {
                // Other states' days can sit in the same orig folder, under their own house folders.
                if (preg_match('{/([a-z]+)_\w+_debates/}', $file->getPathname(), $house) && $house[1] !== 'nt') {
                    continue;
                }
                try {
                    $day = NtDay::fromDirectory($file->getPath());
                } catch (\Throwable $e) {
                    $failed++;
                    $this->components->error($file->getPath() . ': ' . $e->getMessage());
                    continue;
                }
                if (($from === '' || $day->date >= $from) && ($to === '' || $day->date <= $to)) {
                    $days[$file->getPath()] = $day;
                }
            }
        }
        uasort($days, fn (NtDay $a, NtDay $b): int => $a->date <=> $b->date);
        return $days;
    }

}
