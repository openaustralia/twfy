<?php

namespace OpenAustralia\TWFY\States;

use OpenAustralia\TWFY\Enums\State;
use OpenAustralia\TWFY\Parliament\StateChamber;

/**
 * Reads a state's people.csv and members.csv from the parser's data/<state> folder into stints, and checks them.
 *
 * The files are kept by hand, so a mistake is named by file and line, and nothing is read past it. The state's own id
 * for a member is in a column named after it, such as "vic id".
 */
class StateMembersCsv
{
    /**
     * The values member.entered_reason accepts.
     */
    private const ENTERED_REASONS = [
        'unknown', 'general_election', 'by_election', 'changed_party', 'reinstated', 'appointed', 'devolution',
        'election', 'accession', 'regional_election', 'replaced_in_region', 'became_presiding_officer',
    ];

    /**
     * The values member.left_reason accepts.
     */
    private const LEFT_REASONS = [
        'unknown', 'still_in_office', 'general_election', 'general_election_standing', 'general_election_not_standing',
        'changed_party', 'died', 'declared_void', 'resigned', 'disqualified', 'became_peer', 'devolution',
        'dissolution', 'retired', 'regional_election', 'became_presiding_officer',
    ];

    /**
     * The column that holds the state's own member id, such as "vic id".
     */
    private readonly string $idColumn;

    /**
     * Reads one state's files.
     */
    public function __construct(private readonly State $state)
    {
        $this->idColumn = $state->value.' id';
    }

    /**
     * Reads both files in a folder.
     *
     * @param  string  $directory
     *                             The folder holding people.csv and members.csv.
     * @return list<StateStint>
     *                          Each stint, with its person's name.
     *
     * @throws StateImportException
     *                              When a file is missing or has a mistake. The message says where.
     */
    public function read(string $directory): array
    {
        $people = $this->people($directory.'/people.csv');
        $stints = [];
        $memberIds = [];
        foreach (self::rows($directory.'/members.csv', ['member id', $this->idColumn, 'name', 'chamber', 'electorate', 'party', 'date of election', 'type of election', 'date ceased to be a member', 'reason']) as $line => $row) {
            $where = "members.csv line $line";
            $memberId = $this->id($row['member id'], $where, 'member id');
            if (isset($memberIds[$memberId])) {
                throw new StateImportException("$where: member id $memberId is already used on line {$memberIds[$memberId]}");
            }
            $memberIds[$memberId] = $line;
            $id = $this->id($row[$this->idColumn], $where);
            if (! StateMembers::validStateId($this->state, $id)) {
                $rule = $this->state === State::WesternAustralia ? 'below a million and end in zero' : 'below 100000';
                throw new StateImportException("$where: {$this->idColumn} $id must be positive and $rule");
            }
            [$lowest, $highest] = StateMembers::memberIdRange($this->state, $id);
            if ($memberId < $lowest || $memberId > $highest) {
                throw new StateImportException("$where: member id $memberId is not $lowest to $highest, the ids for {$this->idColumn} $id");
            }
            $person = $people[$id] ?? throw new StateImportException("$where: {$this->idColumn} $id is not in people.csv");
            $this->checkName($row['name'], $person, $id, $where);
            $left = $this->date($row['date ceased to be a member'], $where);
            $stints[$line] = new StateStint(
                $memberId,
                $id,
                $this->chamber($row['chamber'], $where),
                $person['title'],
                $person['first name'],
                $person['last name'],
                $row['electorate'],
                $row['party'],
                $this->date($row['date of election'], $where),
                $this->reason($row['type of election'], self::ENTERED_REASONS, 'unknown', $where),
                $left,
                $this->reason($row['reason'], self::LEFT_REASONS, $left === null ? 'still_in_office' : 'unknown', $where),
                $this->dob($person['dob'] ?? '', $id),
            );
        }
        if ($stints === []) {
            throw new StateImportException('members.csv lists nobody');
        }
        $this->checkOverlaps($stints);

        return array_values($stints);
    }

    /**
     * Reads the parser's person-links.csv, which says which of the state's members are also someone in another
     * parliament.
     *
     * @param  string  $path
     *                        The file. Without one, nobody is linked.
     * @return array<int, int>
     *                         The person_id each linked member keeps, by the state's member id. Rows for other states are left out.
     *
     * @throws StateImportException
     *                              When the file has a mistake. The message says where.
     */
    public function links(string $path): array
    {
        if (! is_file($path)) {
            return [];
        }
        $links = [];
        foreach (self::rows($path, ['person id', 'state', 'state id', 'name']) as $line => $row) {
            if (strtoupper($row['state']) !== $this->state->abbreviation()) {
                continue;
            }
            $where = "person-links.csv line $line";
            $stateId = $this->id($row['state id'], $where, 'state id');
            if (isset($links[$stateId])) {
                throw new StateImportException("$where: {$this->idColumn} $stateId is listed twice");
            }
            $links[$stateId] = $this->id($row['person id'], $where, 'person id');
        }

        return $links;
    }

    /**
     * Reads people.csv.
     *
     * @return array<int, array<string, string>>
     *                                           Each person's row, by the state's id.
     */
    private function people(string $path): array
    {
        $people = [];
        foreach (self::rows($path, [$this->idColumn, 'title', 'first name', 'last name']) as $line => $row) {
            $id = $this->id($row[$this->idColumn], "people.csv line $line");
            if (isset($people[$id])) {
                throw new StateImportException("people.csv line $line: {$this->idColumn} $id is listed twice");
            }
            $people[$id] = $row;
        }

        return $people;
    }

    /**
     * The rows of a CSV file, by line number, keyed by the header.
     *
     * @param  string  $path
     *                        The file.
     * @param  list<string>  $columns
     *                                 The columns it must have. Others are ignored, and the order does not matter.
     * @return \Generator<int, array<string, string>>
     *                                                Each row, with blank lines left out.
     */
    public static function rows(string $path, array $columns): \Generator
    {
        if (! is_readable($path)) {
            throw new StateImportException("Can't read $path");
        }
        $file = fopen($path, 'r');
        try {
            $header = array_map(fn (?string $name): string => strtolower(trim((string) $name)), (array) fgetcsv($file, escape: ''));
            if (array_diff($columns, $header) !== []) {
                throw new StateImportException(basename($path).' needs the columns: '.implode(', ', $columns));
            }
            for ($line = 2; ($fields = fgetcsv($file, escape: '')) !== false; $line++) {
                if ($fields === [null]) {
                    continue;
                }
                yield $line => array_combine($header, array_map('trim', array_pad($fields, count($header), '')));
            }
        } finally {
            fclose($file);
        }
    }

    /**
     * Checks that no person has two stints at once.
     *
     * A stint ends on the day the next begins, as when someone changes party, so periods that only meet at a date are
     * fine. A blank start or end counts as unbounded, so two stints with no dates for one person overlap.
     *
     * @param  array<int, StateStint>  $stints
     *                                          The stints, by the line they are on.
     */
    private function checkOverlaps(array $stints): void
    {
        $byPerson = [];
        foreach ($stints as $line => $stint) {
            foreach ($byPerson[$stint->stateId] ?? [] as $earlierLine => $earlier) {
                if (($stint->entered ?? '') < ($earlier->left ?? '9999-12-31') && ($earlier->entered ?? '') < ($stint->left ?? '9999-12-31')) {
                    throw new StateImportException("members.csv line $line: {$this->idColumn} {$stint->stateId} is a member at the same time on line $earlierLine");
                }
            }
            $byPerson[$stint->stateId][$line] = $stint;
        }
    }

    /**
     * Checks that the name written beside an id in members.csv is the person's in people.csv.
     *
     * The name is only there to make the file readable, but it catches an id typed wrongly, which would otherwise give
     * a party or a date to the wrong person.
     *
     * @param  string  $written
     *                           The name on the members.csv line.
     * @param  array<string, string>  $person
     *                                         The person's row in people.csv.
     * @param  int  $id
     *                   The state's id.
     * @param  string  $where
     *                         The file and line, for the message.
     */
    private function checkName(string $written, array $person, int $id, string $where): void
    {
        $expected = trim($person['first name'].' '.$person['last name']);
        if (mb_strtolower($written) !== mb_strtolower($expected)) {
            throw new StateImportException("$where: the name '$written' is not {$this->idColumn} $id's name in people.csv, '$expected'");
        }
    }

    /**
     * An id, such as the state's id or a member id.
     */
    private function id(string $text, string $where, ?string $what = null): int
    {
        $what ??= $this->idColumn;

        return ctype_digit($text) && $text !== '' ? (int) $text : throw new StateImportException("$where: '$text' is not a number in the $what column");
    }

    /**
     * A chamber, as the state's parliament names it.
     */
    private function chamber(string $text, string $where): StateChamber
    {
        $names = array_map(fn (StateChamber $chamber): string => $chamber->apiName(), $this->state->chambers());

        return collect($this->state->chambers())->first(fn (StateChamber $chamber): bool => $chamber->apiName() === $text)
          ?? throw new StateImportException("$where: '$text' is not ".implode(' or ', $names));
    }

    /**
     * A date written d.m.yyyy, as YYYY-MM-DD, or null when it is blank.
     */
    private function date(string $text, string $where): ?string
    {
        if ($text === '') {
            return null;
        }
        if (! preg_match('/^(\d{1,2})\.(\d{1,2})\.(\d{4})$/', $text, $match) || ! checkdate((int) $match[2], (int) $match[1], (int) $match[3])) {
            throw new StateImportException("$where: '$text' is not a date written d.m.yyyy");
        }

        return sprintf('%04d-%02d-%02d', $match[3], $match[2], $match[1]);
    }

    /**
     * A date of birth written YYYY-MM-DD, as the parser's fetchers write it, or null when it is blank.
     */
    private function dob(string $text, int $id): ?string
    {
        if ($text === '') {
            return null;
        }
        if (! preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $text, $match) || ! checkdate((int) $match[2], (int) $match[3], (int) $match[1])) {
            throw new StateImportException("people.csv: '$text' is not a date of birth written YYYY-MM-DD, for {$this->idColumn} $id");
        }

        return $text;
    }

    /**
     * A reason, which can be blank.
     *
     * @param  string  $text
     *                        What the file says.
     * @param  list<string>  $allowed
     *                                 The values the database accepts.
     * @param  string  $default
     *                           What a blank reason means.
     * @param  string  $where
     *                         The file and line, for the message when the reason is not allowed.
     */
    private function reason(string $text, array $allowed, string $default, string $where): string
    {
        if ($text === '') {
            return $default;
        }

        return in_array($text, $allowed, true) ? $text : throw new StateImportException("$where: '$text' is not one of ".implode(', ', $allowed));
    }
}
