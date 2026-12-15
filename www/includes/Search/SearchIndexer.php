<?php

namespace OpenAustralia\TWFY\Search;

use Illuminate\Database\Query\Builder;
use OpenAustralia\TWFY\Models\Hansard;
use OpenAustralia\TWFY\Models\Indexbatch;

/**
 * Writes Hansard into the Xapian search index, one document per item, as the search pages read it.
 *
 * Each document's data is the item's gid without "uk.org.publicwhip/". Its terms are its words with their positions,
 * the gid itself, and "speaker:", "major:", "parliament:" and "batch:" terms. Its values are, by slot: 0 the time it
 * was said, 2 its day, 3 and 4 its section and subsection, 5 the speaker's party, 6 when it was loaded with its
 * position, 7 the page it is on, which search results are grouped by, and 8 its parliament, which results are counted
 * by.
 */
final class SearchIndexer {

    private const GID_PREFIX = 'uk.org.publicwhip/';

    /**
     * Opens the index to write.
     *
     * @param \XapianWritableDatabase $database
     *   The index.
     * @param int $batch
     *   The batch number every document written gets, which alerts use to find what is new.
     */
    public function __construct(private \XapianWritableDatabase $database, private int $batch) {
    }

    /**
     * Opens the index in a folder, creating it if it is not there, with the next batch number.
     */
    public static function open(string $path): self {
        return new self(new \XapianWritableDatabase($path, \Xapian::DB_CREATE_OR_OPEN), (int) Indexbatch::query()->max('indexbatch_id') + 1);
    }

    /**
     * The items search can find, with what the index needs of each.
     *
     * Raw SQL works out the times, as MySQL's own time zone has always turned them into the numbers the index sorts by.
     * They are whole seconds, so every one pads to the same ten digits and sorts in order as text, the years before
     * 2001 included.
     */
    public static function items(): Builder {
        return Hansard::query()
          ->toBase()
          ->join('epobject', 'epobject.epobject_id', '=', 'hansard.epobject_id')
          ->leftJoin('member', 'member.member_id', '=', 'hansard.speaker_id')
          ->where(fn (Builder $query) => $query->where('hansard.major', '<', SearchableHouses::FIRST_STATE_MAJOR)->orWhereIn('hansard.major', SearchableHouses::stateMajors()))
          ->select([
              'epobject.epobject_id',
              'epobject.body',
              'member.person_id',
              'member.party',
              'hansard.hdate',
              'hansard.gid',
              'hansard.major',
              'hansard.section_id',
              'hansard.subsection_id',
              'hansard.hpos',
          ])
          ->selectRaw("floor(unix_timestamp(concat(hansard.hdate, ' ', if(hansard.htime, hansard.htime, 0)))) as unix_time")
          ->selectRaw('floor(unix_timestamp(hansard.created)) as created');
    }

    /**
     * Indexes the items, a day at a time, oldest first, and records the batch if any were written.
     *
     * @param \Illuminate\Database\Query\Builder $items
     *   Which items, from items().
     * @param \Closure(string, int): void $indexed
     *   Told each day and how many items of it were written.
     *
     * @return int
     *   How many items were written.
     */
    public function index(Builder $items, \Closure $indexed): int {
        $total = 0;
        $days = (clone $items)->select('hansard.hdate')->distinct()->orderBy('hansard.hdate')->pluck('hdate');
        foreach ($days as $day) {
            $rows = (clone $items)->where('hansard.hdate', $day)->orderBy('hansard.major')->orderBy('hansard.hpos')->get();
            foreach ($rows as $row) {
                $gid = self::shortGid($row->gid);
                $this->database->replace_document($gid, $this->document($row, $gid));
            }
            $this->database->commit();
            $total += $rows->count();
            $indexed((string) $day, $rows->count());
        }
        if ($total > 0) {
            Indexbatch::query()->forceCreate(['indexbatch_id' => $this->batch, 'created' => Indexbatch::query()->getConnection()->raw('now()')]);
        }
        return $total;
    }

    /**
     * Removes the documents for items no longer in the database.
     *
     * @return array{removed: list<string>, missing: list<string>}
     *   The gids removed from the index, and the gids of items search should find that the index lacks.
     */
    public function check(): array {
        $wanted = array_flip(array_map(self::shortGid(...), self::items()->select('hansard.gid')->pluck('hansard.gid')->all()));
        $removed = [];
        $seen = [];
        $end = $this->database->allterms_end();
        for ($term = $this->database->allterms_begin(); !$term->equals($end); $term->next()) {
            $gid = $term->get_term();
            if (preg_match('#^[a-z]+/\d{4}-\d{2}-\d{2}\.#', $gid) !== 1) {
                continue;
            }
            if (isset($wanted[$gid])) {
                $seen[$gid] = true;
            }
            else {
                $removed[] = $gid;
            }
        }
        foreach ($removed as $gid) {
            $this->database->delete_document($gid);
        }
        $this->database->commit();

        return ['removed' => $removed, 'missing' => array_keys(array_diff_key($wanted, $seen))];
    }

    /**
     * The index's document for an item.
     */
    private function document(\stdClass $row, string $gid): \XapianDocument {
        $document = new \XapianDocument();
        $document->set_data($gid);
        $document->add_term('speaker:' . ($row->person_id ? $row->person_id : 'none'));
        $document->add_term('major:' . $row->major);
        $document->add_term('batch:' . $this->batch);
        $document->add_term('parliament:' . SearchableHouses::parliament((int) $row->major));
        $document->add_term($gid);
        $document->add_value(0, sprintf('%010s', $row->unix_time));
        $document->add_value(2, (string) $row->hdate);
        $document->add_value(3, (string) $row->section_id);
        $document->add_value(4, (string) $row->subsection_id);
        $document->add_value(5, strtolower((string) $row->party));
        $document->add_value(6, sprintf('%010s', $row->created) . ':' . sprintf('%05s', $row->hpos));
        $document->add_value(7, $row->section_id . ':' . ((int) $row->subsection_id === 0 ? $row->epobject_id : $row->subsection_id));
        $document->add_value(8, SearchableHouses::parliament((int) $row->major));
        foreach (IndexedWords::of((string) $row->body) as $position => $word) {
            $document->add_posting($word, $position + 1);
        }
        return $document;
    }

    /**
     * A gid as the index holds it, without "uk.org.publicwhip/".
     */
    public static function shortGid(string $gid): string {
        return str_starts_with($gid, self::GID_PREFIX) ? substr($gid, strlen(self::GID_PREFIX)) : $gid;
    }

}
