<?php

namespace OpenAustralia\TWFY\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use OpenAustralia\TWFY\Enums\State;
use OpenAustralia\TWFY\States\StateImportException;
use OpenAustralia\TWFY\States\StateMembers;
use OpenAustralia\TWFY\States\StateMembersCsv;

/**
 * Loads a state's members files, which the parser keeps in data/<state>, into the member table.
 */
class LoadStateMembersCommand extends Command {

    use HoldsHansardLoadLock;

    protected $signature = 'hansard:load-state-members
        {state : The state, such as nsw or vic}
        {directory : The folder holding people.csv and members.csv, such as ../openaustralia-parser/data/vic}
        {--links= : The file of people who are the same person in another parliament. Default: person-links.csv beside the folder}';

    protected $description = "Loads a state's members files (people.csv and members.csv) into the member table, linking people who are also in another parliament";

    /**
     * Saves every named member in the files, or none if a file has a mistake.
     */
    public function load(): int {
        $state = State::tryFrom(strtolower((string) $this->argument('state')));
        if ($state === null || !$state->isLoaded()) {
            $this->components->error("'{$this->argument('state')}' is not a state with members to load");
            return self::FAILURE;
        }
        $directory = rtrim((string) $this->argument('directory'), '/');
        $csv = new StateMembersCsv($state);
        try {
            $stints = $csv->read($directory);
            $members = new StateMembers($state, $csv->links((string) ($this->option('links') ?: dirname($directory) . '/person-links.csv')));
        }
        catch (StateImportException $e) {
            $this->components->error($e->getMessage());
            return self::FAILURE;
        }

        $named = array_filter($stints, fn ($stint): bool => $stint->isNamed());
        $marked = 0;
        DB::transaction(function () use ($named, $members, &$marked): void {
            foreach ($named as $stint) {
                $members->save($stint);
                $this->components->twoColumnDetail(trim("{$stint->title} {$stint->first} {$stint->last}"), "saved as {$stint->memberId}");
            }
            $marked = $members->markUnlisted(array_map(fn ($stint): int => $stint->memberId, $named));
        });

        $this->components->twoColumnDetail('Members saved', (string) count($named));
        if ($marked > 0) {
            $this->components->twoColumnDetail('Not in the files, end unknown', (string) $marked);
        }
        if (count($named) < count($stints)) {
            $unnamed = array_filter($stints, fn ($stint): bool => !$stint->isNamed());
            $this->components->warn(count($unnamed) . " members have no name in people.csv yet, so they were not saved ({$state->value} id " . implode(', ', array_map(fn ($stint): int => $stint->stateId, $unnamed)) . ').');
        }
        return self::SUCCESS;
    }

}
