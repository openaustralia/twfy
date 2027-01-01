<?php

namespace OpenAustralia\TWFY\Console;

use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use OpenAustralia\TWFY\Enums\House;
use OpenAustralia\TWFY\Models\Member;
use OpenAustralia\TWFY\Models\PostcodeLookup;
use OpenAustralia\TWFY\Support\StoredText;

/**
 * Loads the postcode to electorate list, which the parser keeps in data/postcodes.csv, into postcode_lookup.
 */
class LoadPostcodesCommand extends Command
{
    protected $signature = 'postcodes:load
        {file : The postcodes file, such as ../openaustralia-parser/data/postcodes.csv}
        {--dry-run : Check the file and say what would change, without changing anything}';

    protected $description = 'Replaces the postcode to electorate list with the one in a postcodes.csv file';

    /**
     * Replaces every row, or none if the file has a mistake.
     */
    public function handle(): int
    {
        $rows = $this->read((string) $this->argument('file'));
        if ($rows === null) {
            return self::FAILURE;
        }

        $electorates = $rows->pluck('name')->unique()->filter(fn (string $name): bool => $name !== '');
        $known = $this->federalElectorates(Member::query()->inHouse(House::Representatives));
        $unknown = $electorates->reject(fn (string $name): bool => $known->contains(StoredText::decode($name)));
        if ($unknown->isNotEmpty()) {
            $this->components->error('No Representative has ever sat for '.$unknown->sort()->implode(', '));

            return self::FAILURE;
        }
        $sitting = $this->federalElectorates(Member::query()->inHouse(House::Representatives)->sitting());
        if ($sitting->isEmpty()) {
            $this->components->error('No Representatives are sitting, so there is nothing to check the postcodes against');

            return self::FAILURE;
        }
        $missing = $sitting->diff($electorates->map(fn (string $name): string => StoredText::decode($name)));
        if ($missing->isNotEmpty()) {
            $this->components->error('No postcodes for the sitting electorates '.$missing->sort()->implode(', '));

            return self::FAILURE;
        }

        foreach ($rows->groupBy('name')->sortKeys() as $name => $postcodes) {
            $this->components->twoColumnDetail($name === '' ? '(no electorate)' : $name, $postcodes->count().' postcodes');
        }

        if ($this->option('dry-run')) {
            $this->components->info('Dry run: would replace '.PostcodeLookup::query()->count()." rows with {$rows->count()}.");

            return self::SUCCESS;
        }

        DB::transaction(function () use ($rows): void {
            PostcodeLookup::query()->delete();
            foreach ($rows->chunk(500) as $chunk) {
                PostcodeLookup::query()->insert($chunk->values()->all());
            }
        });
        $this->components->info("Loaded {$rows->count()} postcode rows.");

        return self::SUCCESS;
    }

    /**
     * The file's rows as postcode and name, or null after saying what is wrong with it.
     *
     * @return Collection<int, array{postcode: string, name: string}>|null
     *                                                                     One a line, without the header.
     */
    private function read(string $file): ?Collection
    {
        $handle = is_readable($file) ? fopen($file, 'r') : false;
        if ($handle === false) {
            $this->components->error("Can't read $file");

            return null;
        }
        $header = fgetcsv($handle, escape: '');
        if ($header !== ['postcode', 'electorate']) {
            fclose($handle);
            $this->components->error("$file should start with the header postcode,electorate");

            return null;
        }
        $rows = collect();
        $line = 1;
        while (($row = fgetcsv($handle, escape: '')) !== false) {
            $line++;
            if ($row === [null]) {
                continue;
            }
            if (count($row) !== 2 || ! preg_match('/^\d{4}$/', $row[0])) {
                fclose($handle);
                $this->components->error("$file line $line isn't a postcode and an electorate");

                return null;
            }
            $rows->push(['postcode' => $row[0], 'name' => trim($row[1])]);
        }
        fclose($handle);
        if ($rows->isEmpty()) {
            $this->components->error("$file has no postcodes");

            return null;
        }

        return $rows;
    }

    /**
     * The electorate names of some terms, ready to compare.
     *
     * @param  Builder<Member>  $terms
     *                                  The terms.
     * @return Collection<int, string>
     *                                 Each name once.
     */
    private function federalElectorates(Builder $terms): Collection
    {
        return $terms->distinct()->pluck('constituency')->map(fn (string $name): string => StoredText::decode($name))->unique()->values();
    }
}
