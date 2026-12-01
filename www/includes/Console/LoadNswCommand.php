<?php

namespace OpenAustralia\TWFY\Console;

use Illuminate\Console\Command;
use OpenAustralia\TWFY\Models\Hansard;
use OpenAustralia\TWFY\NswImport\NswDayLoader;
use OpenAustralia\TWFY\NswImport\NswMembers;
use OpenAustralia\TWFY\XmlImport\HansardRowWriter;
use OpenAustralia\TWFY\XmlImport\Messages;

/**
 * Loads NSW Hansard saved by the parser's fetch-nsw.rb into the database.
 */
class LoadNswCommand extends Command {

    protected $signature = 'hansard:load-nsw
        {paths* : A saved day folder under orig/, or any folder that holds some}
        {--from= : Only load days on or after this date (YYYY-MM-DD)}
        {--to= : Only load days on or before this date (YYYY-MM-DD)}';

    protected $description = 'Loads NSW Hansard saved by fetch-nsw.rb into the database';

    /**
     * Loads each day, oldest first. A day that fails is rolled back and reported, and the rest still load.
     */
    public function handle(): int {
        $loader = new NswDayLoader(
          new HansardRowWriter(new Messages(false), !$this->output->isVerbose()),
          new NswMembers(),
        );
        $days = $this->days((array) $this->argument('paths'), $loader);
        if ($days === []) {
            $this->error('No saved days found.');
            return self::FAILURE;
        }

        $failed = 0;
        $connection = Hansard::query()->getConnection();
        foreach ($days as $directory => $day) {
            try {
                $result = $connection->transaction(fn (): array => $loader->load($directory));
            } catch (\Throwable $e) {
                $failed++;
                $this->error($day['date'] . ' ' . $day['chamber']->name . ': ' . $e->getMessage());
                continue;
            }
            $this->line(sprintf(
              '%s %s: %d items, %d members%s%s',
              $day['date'],
              $day['chamber']->name,
              $result['items'],
              $result['members'],
              $result['missing'] > 0 ? ", {$result['missing']} topics were not saved" : '',
              $result['extra'] !== [] ? ', ' . count($result['extra']) . ' stored items no longer in the Hansard' : ''
            ));
        }
        return $failed > 0 ? self::FAILURE : self::SUCCESS;
    }

    /**
     * The saved days under the given paths in the date range, oldest first.
     *
     * @param list<string> $paths
     *   Day folders, or folders holding them.
     * @param \OpenAustralia\TWFY\NswImport\NswDayLoader $loader
     *   Reads each day's details.
     *
     * @return array<string, array{date: string, chamber: \OpenAustralia\TWFY\NswImport\NswChamber, draft: bool, pdf: string}>
     *   Each day's folder and its details.
     */
    private function days(array $paths, NswDayLoader $loader): array {
        $from = (string) $this->option('from');
        $to = (string) $this->option('to');
        $days = [];
        foreach ($paths as $path) {
            $files = is_file($path . '/event.json') ? [$path . '/event.json'] : [];
            if (is_dir($path) && $files === []) {
                $files = array_map(
                  fn (\SplFileInfo $file): string => $file->getPathname(),
                  array_filter(
                    iterator_to_array(new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($path, \FilesystemIterator::SKIP_DOTS))),
                    fn (\SplFileInfo $file): bool => $file->getFilename() === 'event.json'
                  )
                );
            }
            foreach ($files as $file) {
                $directory = dirname($file);
                $day = $loader->describe($directory);
                if (($from === '' || $day['date'] >= $from) && ($to === '' || $day['date'] <= $to)) {
                    $days[$directory] = $day;
                }
            }
        }
        uasort($days, fn (array $a, array $b): int => [$a['date'], $a['chamber']->value] <=> [$b['date'], $b['chamber']->value]);
        return $days;
    }

}
