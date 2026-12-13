<?php

namespace OpenAustralia\TWFY\XmlImport;

use Illuminate\Database\Query\Expression;
use OpenAustralia\TWFY\Models\Epobject;
use OpenAustralia\TWFY\Models\Gidredirect;
use OpenAustralia\TWFY\Models\Hansard;

/**
 * Writes one Hansard item and its text, matching an existing row by gid so that loading a day again updates it.
 *
 * Shared by the loaders that read each parliament's Hansard: DebatesLoader for the federal XML, and the New South
 * Wales loader.
 */
class HansardRowWriter {

    /**
     * The hansard columns a row's values are for, in order. The proof flag has to stay last.
     */
    private const COLUMNS = [
        'gid', 'htype', 'speaker_id', 'major', 'minor', 'section_id', 'subsection_id', 'hpos', 'hdate', 'htime',
        'source_url', 'proof',
    ];

    /**
     * Creates the writer.
     *
     * @param \OpenAustralia\TWFY\XmlImport\Messages $messages
     *   Where progress is printed.
     * @param bool $quiet
     *   True to leave out the "updating" messages.
     */
    public function __construct(private readonly Messages $messages, private readonly bool $quiet = false) {
    }

    /**
     * Saves one item and its text, returning the epobject id.
     *
     * @param string $body
     *   The text.
     * @param list<string|int|null> $row
     *   The hansard values after epobject_id, in the order of COLUMNS.
     */
    public function save(string $body, array $row): int {
        $gid = $row[0];
        Gidredirect::query()->toBase()->where('gid_from', $gid)->delete();

        $existing = Hansard::query()->toBase()->where('gid', $gid)->get();
        if ($existing->count() > 1) {
            throw new \UnexpectedValueException("More than one existing hansard object of same gid $gid");
        }

        if ($existing->count() === 1) {
            $current = $existing->first();
            $epobjectId = (int) $current->epobject_id;
            $text = Epobject::query()->toBase()->where('epobject_id', $epobjectId)->first();
            if ($text === null) {
                $this->messages->say("strange, missing epobject $epobjectId for gid $gid - part of db unexpectedly missing\n");
                $this->messages->say("deleting hansard object $gid and rebuilding\n");
                Hansard::query()->toBase()->where('gid', $gid)->where('epobject_id', $epobjectId)->delete();
            } else {
                $this->update($current, $text->body, $body, $row);
                return $epobjectId;
            }
        }

        $epobjectId = (int) Epobject::query()->toBase()->insertGetId([
            'title' => '',
            'body' => $body,
            'type' => 1,
            'created' => $this->now(),
            'modified' => $this->now(),
        ]);
        Hansard::query()->toBase()->insert(
            ['epobject_id' => $epobjectId] + array_combine(self::COLUMNS, $row) + ['created' => $this->now(), 'modified' => $this->now()],
        );
        return $epobjectId;
    }

    /**
     * Brings an existing item and its text up to date, changing only what differs.
     *
     * @param object $current
     *   The stored hansard row.
     * @param string|null $storedBody
     *   The stored text.
     * @param string $body
     *   The text from the XML.
     * @param list<string|int|null> $row
     *   The new hansard values, as for save().
     */
    private function update(object $current, ?string $storedBody, string $body, array $row): void {
        $stored = array_map(fn (string $column): mixed => $current->$column, self::COLUMNS);
        // A time of "unknown" counts as 00:00:00, as in xml2db.pl's compare_arrays().
        $row = array_map(fn (mixed $value): mixed => (string) $value === 'unknown' ? '00:00:00' : $value, $row);
        $epobjectId = (int) $current->epobject_id;
        $gid = $row[0];
        $last = count($row) - 1;

        if ($this->same(array_slice($stored, 0, $last), array_slice($row, 0, $last))) {
            // Only proof can differ. Leave modified alone, so the search index and alerts see no change.
            if (!$this->same([$stored[$last]], [$row[$last]])) {
                Hansard::query()->toBase()->where('epobject_id', $epobjectId)->update(['proof' => $row[$last]]);
            }
        } else {
            if (!$this->quiet) {
                $this->messages->say("updating hansard object $gid, changing: " . $this->describe($stored, $row) . "\n");
            }
            Hansard::query()->toBase()->where('epobject_id', $epobjectId)->where('gid', $gid)->update(
                array_combine(self::COLUMNS, $row) + ['modified' => $this->now()],
            );
        }

        if (!$this->same([$storedBody], [$body])) {
            if (!$this->quiet) {
                $this->messages->say("updating epobject epid $epobjectId for gid $gid, changing: " . $this->describe([$storedBody], [$body]) . "\n");
            }
            Epobject::query()->toBase()->where('epobject_id', $epobjectId)->update(['body' => $body, 'modified' => $this->now()]);
        }
    }

    /**
     * True when the two lists hold the same values, comparing as strings and NULL only to NULL.
     *
     * @param list<string|int|null> $first
     *   The stored values.
     * @param list<string|int|null> $second
     *   The new values.
     */
    private function same(array $first, array $second): bool {
        $strings = fn (array $values): array => array_map(fn (mixed $value): ?string => $value === null ? null : (string) $value, $values);
        return $strings($first) === $strings($second);
    }

    /**
     * The database's own clock, as the Perl loader uses.
     */
    private function now(): Expression {
        return new Expression('NOW()');
    }

    /**
     * Says what differs between two lists, for the "updating" messages.
     *
     * @param list<string|int|null> $first
     *   The stored values.
     * @param list<string|int|null> $second
     *   The new values.
     */
    private function describe(array $first, array $second): string {
        $text = '';
        foreach ($first as $i => $from) {
            $to = $second[$i];
            if ($from !== null && $to === null) {
                $text .= "at $i value #$from# to <undef>. ";
            } elseif ($from === null && $to !== null) {
                $text .= "at $i value <undef> to #$to#. ";
            } elseif ($from !== null && (string) $from !== (string) $to) {
                $text .= "at $i value #$from# to #$to#. ";
            }
        }
        return $text;
    }

}
