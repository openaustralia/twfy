<?php

namespace OpenAustralia\TWFY\XmlImport;

use OpenAustralia\TWFY\ImportErrors;
use OpenAustralia\TWFY\Models\Epobject;
use OpenAustralia\TWFY\Models\Hansard;

/**
 * Loads the files the parser wrote into the database: the PHP version of xml2db.pl.
 *
 * Debates come first, the House and then the Senate, a day at a time from the oldest. Members come last.
 *
 * A day that fails is recorded in import_errors, and the load carries on with the next day.
 */
class Importer {

    /**
     * How many days failed to load.
     */
    private int $failedDays = 0;

    /**
     * Creates an importer.
     *
     * @param \OpenAustralia\TWFY\XmlImport\Options $options
     *   The command-line options.
     * @param \OpenAustralia\TWFY\XmlImport\Messages $messages
     *   Where progress is printed.
     * @param string $dataDirectory
     *   The parser's output directory with a trailing slash. It holds scrapedxml/.
     * @param string $membersDirectory
     *   The directory of the members files, with a trailing slash.
     */
    public function __construct(
      private readonly Options $options,
      private readonly Messages $messages,
      private readonly string $dataDirectory,
      private readonly string $membersDirectory,
    ) {
    }

    /**
     * Runs the load the options ask for.
     *
     * @return int
     *   How many days failed to load. They are in import_errors.
     */
    public function run(): int {
        self::deleteLonelyEpobjects($this->messages);

        $houses = array_filter([
            'House' => $this->options->debates ? $this->loader('representatives_debates', 1) : null,
            'Senate' => $this->options->senate ? $this->loader('senate_debates', 101) : null,
        ]);
        $days = array_map(fn (DebatesLoader $loader): array => $loader->datesToLoad(), $houses);
        $this->describe($days);
        $this->messages->startDays(array_sum(array_map('count', $days)));
        foreach ($houses as $house => $loader) {
            $this->loadHouse($house, $loader, $days[$house]);
        }
        $this->messages->finishDays();
        if ($this->options->members) {
            (new MembersLoader($this->messages, $this->membersDirectory))->load();
        }
        return $this->failedDays;
    }

    /**
     * Says what the run is about to load, and where to.
     *
     * @param array<string, list<string>> $days
     *   Each house's days to load, oldest first.
     */
    private function describe(array $days): void {
        $database = Hansard::query()->getConnection()->getDatabaseName();
        $this->messages->info("Loading Hansard from {$this->dataDirectory}scrapedxml/ into the $database database\n");
        foreach ($days as $house => $dates) {
            $range = $dates === [] ? '' : ', ' . $dates[0] . ($dates[0] === end($dates) ? '' : ' to ' . end($dates));
            $this->messages->info("  $house: " . count($dates) . (count($dates) === 1 ? ' day' : ' days') . "$range\n");
        }
        if ($this->options->force) {
            $this->messages->info("  --force: rows in the database that the XML no longer has will be deleted\n");
        }
        if ($this->options->members) {
            $this->messages->info("  Members: loaded after the days\n");
        }
    }

    /**
     * A loader for one house's day files.
     */
    private function loader(string $directory, int $major): DebatesLoader {
        return new DebatesLoader($this->options, $this->messages, $this->dataDirectory . 'scrapedxml/' . $directory . '/', $major);
    }

    /**
     * Loads each selected day of one house.
     *
     * @param string $house
     *   The house's name for the progress bar.
     * @param \OpenAustralia\TWFY\XmlImport\DebatesLoader $loader
     *   The house's loader.
     * @param list<string> $dates
     *   The days to load.
     */
    private function loadHouse(string $house, DebatesLoader $loader, array $dates): void {
        $major = $loader->major;
        foreach ($dates as $date) {
            $this->messages->day($house, $date);
            try {
                // One commit a day, not one a row.
                Hansard::query()->getConnection()->transaction(fn () => $loader->loadDay($date));
                $this->recordSuccess($date, $major);
            } catch (\Throwable $error) {
                $this->recordFailure($date, $major, $error->getMessage());
            }
        }
    }

    /**
     * Records that a day failed, replacing the loader's earlier error for it, and carries on.
     *
     * Not being able to record it never stops the run, as the table may not exist yet on a server that has the new
     * code before its migration.
     */
    private function recordFailure(string $date, int $major, string $message): void {
        $this->failedDays++;
        $message = rtrim($message);
        $this->messages->error("ERROR loading $date (major $major): $message\n");
        try {
            ImportErrors::clear($date, $major, 'loader');
            ImportErrors::record($date, $major, 'loader', $message);
        } catch (\Throwable $error) {
            $this->messages->error('Could not record the error in import_errors: ' . $error->getMessage() . "\n");
        }
    }

    /**
     * Clears the loader's earlier errors for a day that loaded.
     */
    private function recordSuccess(string $date, int $major): void {
        try {
            ImportErrors::clear($date, $major, 'loader');
        } catch (\Throwable $error) {
            $this->messages->error('Could not clear import_errors: ' . $error->getMessage() . "\n");
        }
    }

    /**
     * Deletes epobject rows that no hansard row uses, which a failed or forced load can leave behind.
     */
    public static function deleteLonelyEpobjects(Messages $messages): void {
        if (Epobject::query()->toBase()->where('type', '<>', 1)->count() > 0) {
            throw new \RuntimeException('Unknown type not 1 entries in epobject table, lots of code needs fixing');
        }
        $epobjects = Epobject::query()->toBase()->count();
        $hansard = Hansard::query()->toBase()->count();
        if ($epobjects === $hansard) {
            return;
        }
        $messages->info("Fixing up lonely epobjects. Counts: $epobjects $hansard\n");
        $lonely = Epobject::query()->toBase()
          ->whereNotIn('epobject_id', Hansard::query()->toBase()->select('epobject_id'))
          ->pluck('epobject_id')->all();
        $messages->info('Lonely epobject count: ' . count($lonely) . "\n");
        foreach (array_chunk($lonely, 1000) as $chunk) {
            Epobject::query()->toBase()->whereIn('epobject_id', $chunk)->delete();
        }
    }

}
