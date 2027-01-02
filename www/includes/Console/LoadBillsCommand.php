<?php

namespace OpenAustralia\TWFY\Console;

use Illuminate\Console\Command;
use OpenAustralia\TWFY\Bills\BillsLoader;
use OpenAustralia\TWFY\Enums\House;

/**
 * Loads the bills that federal Hansard names, from the XML the parser wrote.
 */
class LoadBillsCommand extends Command
{
    use HoldsHansardLoadLock;

    private const DIRECTORIES = [
        'representatives_debates' => House::Representatives,
        'senate_debates' => House::Senate,
    ];

    protected $signature = 'bills:load
        {directory : The parser\'s scrapedxml folder}
        {--from= : Only load days on or after this date (YYYY-MM-DD)}
        {--to= : Only load days on or before this date (YYYY-MM-DD)}';

    protected $description = 'Loads the bills named in federal Hansard, and links them to the debates already loaded';

    /**
     * Loads each day, newest first. A day that fails is rolled back and reported, and the rest still load.
     *
     * A bill takes its title from the newest day that names it. Going backwards, the later days have already dropped
     * any bill they no longer name by the time an earlier day decides whether its title is the newest.
     */
    private function load(): int
    {
        $days = collect();
        foreach (self::DIRECTORIES as $name => $house) {
            $directory = rtrim((string) $this->argument('directory'), '/')."/$name";
            if (! is_dir($directory)) {
                $this->components->error("There is no $directory");

                return self::FAILURE;
            }
            foreach ($this->days($directory) as $date => $files) {
                $days->push(['house' => $house, 'date' => $date, 'files' => $files]);
            }
        }

        $loader = new BillsLoader;
        $failed = 0;
        $loaded = 0;
        foreach ($days->sortByDesc('date') as ['house' => $house, 'date' => $date, 'files' => $files]) {
            $label = "{$house->title()} $date";
            try {
                $result = $loader->load($house, $date, $files);
            } catch (\Throwable $e) {
                $failed++;
                $this->components->error("$label: {$e->getMessage()}");

                continue;
            }
            $loaded++;
            if ($result['missing'] > 0) {
                $this->components->warn("$label: {$result['missing']} headings are not in the database. Load the day's Hansard first.");
            }
            $this->components->twoColumnDetail($label, "{$result['bills']} bills, {$result['links']} links");
        }
        $this->components->info("Loaded the bills from $loaded days.");

        return $failed > 0 ? self::FAILURE : self::SUCCESS;
    }

    /**
     * The files for each day in the date range. A day can have several, such as 2026-11-26a.xml.
     *
     * @return array<string, list<string>> The files, by date.
     */
    private function days(string $directory): array
    {
        $from = (string) $this->option('from');
        $to = (string) $this->option('to');
        $days = [];
        foreach (glob("$directory/*.xml") ?: [] as $file) {
            if (preg_match('/^(\d{4}-\d\d-\d\d)[a-z]*\.xml$/', basename($file), $match) !== 1) {
                continue;
            }
            if (($from === '' || $match[1] >= $from) && ($to === '' || $match[1] <= $to)) {
                $days[$match[1]][] = $file;
            }
        }

        return $days;
    }
}
