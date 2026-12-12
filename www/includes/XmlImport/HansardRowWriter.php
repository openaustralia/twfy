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
     *   The hansard values after epobject_id: gid, htype, speaker_id, major, minor, section_id, subsection_id,
     *   hpos, hdate, htime, source_url, proof. The proof flag has to stay last.
     */
    public function save(string $body, array $row): int {
        $gid = $row[0];
        Gidredirect::query()->toBase()->where('gid_from', $gid)->delete();

        $existing = Hansard::query()->toBase()->where('gid', $gid)->get();
        if ($existing->count() > 1) {
            throw new \RuntimeException("More than one existing hansard object of same gid $gid");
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

        $now = new Expression('NOW()');
        $epobjectId = (int) Epobject::query()->toBase()->insertGetId([
            'title' => '',
            'body' => $body,
            'type' => 1,
            'created' => $now,
            'modified' => $now,
        ]);
        Hansard::query()->toBase()->insert([
            'epobject_id' => $epobjectId,
            'gid' => $row[0],
            'htype' => $row[1],
            'speaker_id' => $row[2],
            'major' => $row[3],
            'minor' => $row[4],
            'section_id' => $row[5],
            'subsection_id' => $row[6],
            'hpos' => $row[7],
            'hdate' => $row[8],
            'htime' => $row[9],
            'source_url' => $row[10],
            'proof' => $row[11],
            'created' => $now,
            'modified' => $now,
        ]);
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
     *   The new hansard values, as for addPair().
     */
    private function update(object $current, ?string $storedBody, string $body, array $row): void {
        $stored = [
            $current->gid, $current->htype, $current->speaker_id, $current->major, $current->minor,
            $current->section_id, $current->subsection_id, $current->hpos, $current->hdate, $current->htime,
            $current->source_url, $current->proof,
        ];
        $epobjectId = (int) $current->epobject_id;
        $gid = $row[0];
        $last = count($row) - 1;

        $rowNoProof = array_slice($row, 0, $last);
        $storedNoProof = array_slice($stored, 0, $last);
        if ($this->same($storedNoProof, $rowNoProof)) {
            // Only proof can differ. Leave modified alone, so the search index and alerts see no change.
            $storedProof = [$stored[$last]];
            $newProof = [$row[$last]];
            if (!$this->same($storedProof, $newProof)) {
                Hansard::query()->toBase()->where('epobject_id', $epobjectId)->update(['proof' => $row[$last]]);
            }
        } elseif (!$this->same($stored, $row)) {
            if (!$this->quiet) {
                $this->messages->say("updating hansard object $gid, changing: " . $this->describe($stored, $row) . "\n");
            }
            Hansard::query()->toBase()->where('epobject_id', $epobjectId)->where('gid', $gid)->update([
                'gid' => $row[0],
                'htype' => $row[1],
                'speaker_id' => $row[2],
                'major' => $row[3],
                'minor' => $row[4],
                'section_id' => $row[5],
                'subsection_id' => $row[6],
                'hpos' => $row[7],
                'hdate' => $row[8],
                'htime' => $row[9],
                'source_url' => $row[10],
                'proof' => $row[11],
                'modified' => new Expression('NOW()'),
            ]);
        }

        $storedText = [$storedBody];
        $newBody = [$body];
        if (!$this->same($storedText, $newBody)) {
            if (!$this->quiet) {
                $this->messages->say("updating epobject epid $epobjectId for gid $gid, changing: " . $this->describe([$storedBody], [$body]) . "\n");
            }
            Epobject::query()->toBase()->where('epobject_id', $epobjectId)->update(['body' => $body, 'modified' => new Expression('NOW()')]);
        }
    }

    /**
     * True when the two lists hold the same values, comparing as strings and NULL only to NULL.
     *
     * A time of "unknown" in the second list counts as 00:00:00, as in xml2db.pl's compare_arrays().
     *
     * @param list<string|int|null> $first
     *   The stored values.
     * @param list<string|int|null> $second
     *   The new values. An "unknown" in it is changed to 00:00:00.
     */
    private function same(array $first, array &$second): bool {
        if (count($first) !== count($second)) {
            return false;
        }
        foreach ($first as $i => $value) {
            if ($value === null && $second[$i] === null) {
                continue;
            }
            if ($value === null || $second[$i] === null) {
                return false;
            }
            if ((string) $second[$i] === 'unknown') {
                $second[$i] = '00:00:00';
            }
            if ((string) $value !== (string) $second[$i]) {
                return false;
            }
        }
        return true;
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
