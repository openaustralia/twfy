<?php

namespace OpenAustralia\TWFY\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use OpenAustralia\TWFY\NswImport\NswImportException;
use OpenAustralia\TWFY\NswImport\NswMembers;
use OpenAustralia\TWFY\NswImport\NswMembersCsv;

/**
 * Loads the NSW members files the parser keeps in data/nsw into the member table.
 */
class LoadNswMembersCommand extends Command {

    protected $signature = 'hansard:load-nsw-members
        {directory : The folder holding people.csv and members.csv, such as ../openaustralia-parser/data/nsw}';

    protected $description = 'Loads the NSW members files (people.csv and members.csv) into the member table';

    /**
     * Saves every named member in the files, or none if a file has a mistake.
     */
    public function handle(NswMembersCsv $csv, NswMembers $members): int {
        try {
            $stints = $csv->read((string) $this->argument('directory'));
        }
        catch (NswImportException $e) {
            $this->components->error($e->getMessage());
            return self::FAILURE;
        }

        $named = array_filter($stints, fn ($stint): bool => $stint->isNamed());
        DB::transaction(function () use ($named, $members): void {
            foreach ($named as $stint) {
                $members->save($stint);
            }
        });

        $this->components->twoColumnDetail('Members saved', (string) count($named));
        if (count($named) < count($stints)) {
            $unnamed = array_filter($stints, fn ($stint): bool => !$stint->isNamed());
            $this->components->warn(count($unnamed) . ' members have no name in people.csv yet, so they were not saved (nsw id ' . implode(', ', array_map(fn ($stint): int => $stint->nswId, $unnamed)) . ').');
        }
        return self::SUCCESS;
    }

}
