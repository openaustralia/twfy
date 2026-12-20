<?php

namespace OpenAustralia\TWFY\Console;

use Illuminate\Console\Command;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use OpenAustralia\TWFY\Search\SearchIndexer;
use OpenAustralia\TWFY\XmlImport\HansardLoadLock;

/**
 * Writes Hansard into the Xapian search index, in place of search/index.pl.
 */
class SearchIndexCommand extends Command {

    protected $signature = 'search:index
        {--db= : The index folder, XAPIANDB by default}
        {--since-file= : A file holding when the last run started: only items changed since then are indexed, and the file is updated}
        {--from= : Only index days on or after this date (YYYY-MM-DD)}
        {--to= : Only index days on or before this date (YYYY-MM-DD)}
        {--major= : Only index this section, such as 101 for the Senate}
        {--check : Remove items no longer in the database from the index, and list any it lacks}';

    protected $description = 'Writes Hansard into the Xapian search index, printing each day as it goes';

    /**
     * Indexes the items asked for, or with --check, tidies the index.
     */
    public function handle(): int {
        $path = $this->option('db') ?: (defined('XAPIANDB') ? XAPIANDB : '');
        if ($path === '') {
            $this->components->error('No index folder: give --db, or set XAPIANDB in conf/general.');
            return self::FAILURE;
        }
        $indexer = SearchIndexer::open($path);

        if ($this->option('check')) {
            return $this->check($indexer);
        }

        $items = SearchIndexer::items();
        foreach (['from' => '>=', 'to' => '<='] as $option => $operator) {
            if ($this->option($option)) {
                $items->where('hansard.hdate', $operator, Carbon::createFromFormat('!Y-m-d', $this->option($option))->toDateString());
            }
        }
        if ($this->option('major')) {
            $items->where('hansard.major', (int) $this->option('major'));
        }

        $sinceFile = $this->option('since-file');
        // A load saves a day in one transaction, so rows it has not committed are invisible here but get timestamps
        // earlier than the marker this run saves. Without the lock, the next run would skip them for good.
        if ($sinceFile && !HansardLoadLock::acquire()) {
            $this->components->error('A Hansard load is running against this database. Try again when it has finished.');
            return self::FAILURE;
        }
        try {
            return $this->indexItems($indexer, $items, $sinceFile);
        }
        finally {
            if ($sinceFile) {
                HansardLoadLock::release();
            }
        }
    }

    /**
     * Indexes the items, and with a since file, records when the run started.
     *
     * @param \OpenAustralia\TWFY\Search\SearchIndexer $indexer
     *   The open index.
     * @param \Illuminate\Database\Query\Builder $items
     *   The items to index.
     * @param string|null $sinceFile
     *   The file holding when the last run started, if one was given.
     */
    private function indexItems(SearchIndexer $indexer, Builder $items, ?string $sinceFile): int {
        $started = $items->getConnection()->scalar('select unix_timestamp(now())');
        if ($sinceFile && is_file($sinceFile)) {
            $items->where('hansard.modified', '>=', $items->getConnection()->raw('from_unixtime(' . (int) file_get_contents($sinceFile) . ')'));
        }

        $total = $indexer->index($items, fn (string $day, int $count) => $this->line("Indexed {$day}: {$count} items"));
        $this->components->info("Indexed {$total} items.");

        if ($sinceFile) {
            file_put_contents($sinceFile . '.tmp', (string) $started);
            rename($sinceFile . '.tmp', $sinceFile);
        }
        return self::SUCCESS;
    }

    /**
     * Removes what the database no longer has, and lists what the index lacks.
     */
    private function check(SearchIndexer $indexer): int {
        $result = $indexer->check();
        foreach ($result['removed'] as $gid) {
            $this->line("Removed {$gid}");
        }
        foreach ($result['missing'] as $gid) {
            $this->components->warn("Not in the index: {$gid}");
        }
        $this->components->info(count($result['removed']) . ' removed, ' . count($result['missing']) . ' missing.');
        return $result['missing'] === [] ? self::SUCCESS : self::FAILURE;
    }

}
