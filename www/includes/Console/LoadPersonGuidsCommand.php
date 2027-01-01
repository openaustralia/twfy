<?php

namespace OpenAustralia\TWFY\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use OpenAustralia\TWFY\Models\PersonGuid;
use OpenAustralia\TWFY\States\PersonGuidsCsv;
use OpenAustralia\TWFY\States\StateImportException;

/**
 * Loads the permanent person ids, which the parser keeps in its data folder, into the person_guids table.
 */
class LoadPersonGuidsCommand extends Command
{
    protected $signature = 'hansard:load-person-guids
        {directory : The parser\'s data folder, such as ../openaustralia-parser/data}';

    protected $description = "Replaces the permanent person ids in the database with the ones in the parser's data folder";

    /**
     * Saves every id in the files, or changes nothing if a file has a mistake.
     */
    public function handle(PersonGuidsCsv $csv): int
    {
        try {
            $rows = $csv->read(rtrim((string) $this->argument('directory'), '/'));
        } catch (StateImportException $e) {
            $this->components->error($e->getMessage());

            return self::FAILURE;
        }

        DB::transaction(function () use ($rows): void {
            PersonGuid::query()->delete();
            foreach (array_chunk($rows, 1000) as $chunk) {
                PersonGuid::insert($chunk);
            }
        });
        $replaced = count(array_filter($rows, fn (array $row): bool => $row['replaced_by'] !== null));
        $this->components->twoColumnDetail('People with a permanent id', (string) (count($rows) - $replaced));
        $this->components->twoColumnDetail('Replaced ids', (string) $replaced);

        return self::SUCCESS;
    }
}
