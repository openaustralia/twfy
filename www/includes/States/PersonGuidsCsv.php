<?php

namespace OpenAustralia\TWFY\States;

use OpenAustralia\TWFY\Enums\State;
use OpenAustralia\TWFY\Models\PersonGuid;

/**
 * Reads the permanent person ids the parser keeps in its data folder, and works out the person_id each stands for.
 */
class PersonGuidsCsv
{
    /**
     * What the parser adds to a federal person count to make a person_id.
     */
    private const FEDERAL_OFFSET = 10000;

    /**
     * Reads person-guids.csv, person-guid-redirects.csv and person-links.csv.
     *
     * @param  string  $directory
     *                             The parser's data folder.
     * @return list<array{guid: string, person_id: int, replaced_by: string|null}>
     *                                                                             A row for each id, replaced ones included.
     *
     * @throws StateImportException
     *                              When a file is missing or has a mistake. The message says where.
     */
    public function read(string $directory): array
    {
        $people = $this->people($directory);
        $redirects = [];
        foreach (StateMembersCsv::rows("$directory/person-guid-redirects.csv", ['old guid', 'new guid']) as $line => $row) {
            $where = "person-guid-redirects.csv line $line";
            $old = $this->guid($row['old guid'], $where);
            if (isset($people[$old])) {
                throw new StateImportException("$where: $old is still in person-guids.csv");
            }
            $redirects[$old] = $this->guid($row['new guid'], $where);
        }

        $rows = [];
        foreach ($people as $guid => $personId) {
            $rows[] = ['guid' => $guid, 'person_id' => $personId, 'replaced_by' => null];
        }
        foreach ($redirects as $old => $new) {
            // An id that replaced another can be replaced in turn, so follow them to the one still in use.
            for ($steps = 0; isset($redirects[$new]) && $steps < count($redirects); $steps++) {
                $new = $redirects[$new];
            }
            $personId = $people[$new] ?? throw new StateImportException("person-guid-redirects.csv: $old leads to $new, which is not in person-guids.csv");
            $rows[] = ['guid' => $old, 'person_id' => $personId, 'replaced_by' => $new];
        }

        return $rows;
    }

    /**
     * The person_id of each id in person-guids.csv. Someone in two parliaments has a row for each, with the same id.
     *
     * @return array<string, int>
     *                            The person_id, by permanent id.
     */
    private function people(string $directory): array
    {
        $people = [];
        $guids = [];
        $members = [];
        foreach (StateMembersCsv::rows("$directory/person-guids.csv", ['guid', 'parliament', 'id']) as $line => $row) {
            $where = "person-guids.csv line $line";
            $guid = $this->guid($row['guid'], $where);
            if (! ctype_digit($row['id'])) {
                throw new StateImportException("$where: '{$row['id']}' is not a number in the id column");
            }
            if ($row['parliament'] === 'federal') {
                $personId = self::FEDERAL_OFFSET + (int) $row['id'];
            } else {
                $state = State::tryFrom(strtolower($row['parliament']));
                if ($state === null || ! $state->isLoaded()) {
                    throw new StateImportException("$where: '{$row['parliament']}' is not federal or a state with members to load");
                }
                $members[$state->value] ??= new StateMembers($state, (new StateMembersCsv($state))->links("$directory/person-links.csv"));
                $personId = $members[$state->value]->personIdFor((int) $row['id']);
            }
            if (($people[$guid] ?? $personId) !== $personId || ($guids[$personId] ?? $guid) !== $guid) {
                throw new StateImportException("$where: $guid and person $personId do not match an earlier line");
            }
            $people[$guid] = $personId;
            $guids[$personId] = $guid;
        }
        if ($people === []) {
            throw new StateImportException('person-guids.csv lists nobody');
        }

        return $people;
    }

    /**
     * A permanent id, checked to be one.
     */
    private function guid(string $text, string $where): string
    {
        return preg_match('/^'.preg_quote(PersonGuid::PREFIX, '/').'[0-9a-f-]{36}$/', $text) === 1
          ? $text
          : throw new StateImportException("$where: '$text' is not a permanent person id");
    }
}
