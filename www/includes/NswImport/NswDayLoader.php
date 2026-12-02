<?php

namespace OpenAustralia\TWFY\NswImport;

use OpenAustralia\TWFY\Enums\HansardType;
use OpenAustralia\TWFY\Models\Epobject;
use OpenAustralia\TWFY\Models\Hansard;
use OpenAustralia\TWFY\XmlImport\HansardRowWriter;

/**
 * Loads one NSW sitting day for one chamber, from the folder fetch-nsw.rb saved, into the hansard and epobject tables.
 *
 * Gids are the chamber's prefix, the date, the topic's place in the day and the item's place in the topic, so loading
 * a day again updates the rows it made before.
 */
class NswDayLoader {

    private const PDF_URL = 'https://api.parliament.nsw.gov.au/api/hansard/search/daily/pdf/';

    /**
     * Where the next item goes: the ids of the heading it is under, its place in the day, and the last proceeding.
     */
    private int $section = 0;

    private int $subsection = 0;

    private int $hpos = 0;

    private ?string $proceeding = null;

    /**
     * Creates the loader.
     *
     * @param \OpenAustralia\TWFY\XmlImport\HansardRowWriter $writer
     *   Saves each item.
     * @param \OpenAustralia\TWFY\NswImport\NswMembers $members
     *   Makes member rows for speakers.
     * @param \OpenAustralia\TWFY\NswImport\NswFragmentParser $parser
     *   Reads the fragments.
     */
    public function __construct(
      private readonly HansardRowWriter $writer,
      private readonly NswMembers $members,
      private readonly NswFragmentParser $parser = new NswFragmentParser(),
    ) {
    }

    /**
     * The date and chamber of a saved day.
     *
     * @return array{date: string, chamber: \OpenAustralia\TWFY\NswImport\NswChamber, draft: bool, pdf: string}
     *   The listing entry's details.
     */
    public function describe(string $directory): array {
        $event = json_decode((string) file_get_contents($directory . '/event.json'), true, 512, JSON_THROW_ON_ERROR);
        return [
            'date' => $event['date'],
            'chamber' => NswChamber::fromName($event['Chamber']),
            'draft' => (bool) $event['Uncorrected'],
            'pdf' => (string) $event['PdfDocId'],
        ];
    }

    /**
     * Loads a day.
     *
     * @param string $directory
     *   The day's folder, holding event.json, toc.xml and fragments/.
     *
     * @return array{items: int, members: int, missing: int, removed: int}
     *   How many items and members were written, how many fragments the table of contents lists that were not
     *   saved, and how many items stored for the day by an earlier load this one no longer has.
     *
     *   Those old items are deleted, so a day is replaced as a whole, unless a topic's fragment was not saved or
     *   nothing was written, when nothing is deleted. Call this inside a transaction, so nobody sees the day half
     *   replaced and a failure changes nothing.
     */
    public function load(string $directory): array {
        $day = $this->describe($directory);
        [$fragments, $missing] = $this->fragments($directory);
        $memberIds = $this->ensureMembers($fragments, $day);

        $this->section = $this->subsection = $this->hpos = 0;
        $this->proceeding = null;
        $written = [];
        foreach ($fragments as $position => $fragment) {
            array_push($written, ...$this->write($fragment, $position, $day, $memberIds));
        }

        // A load that is short of topics must not delete what an earlier, fuller load stored for them.
        $removed = $missing === 0 && $written !== [] ? $this->removeStale($day, $written) : 0;

        return ['items' => count($written), 'members' => count($memberIds), 'missing' => $missing, 'removed' => $removed];
    }

    /**
     * Deletes the day's stored items that a load did not write, and returns how many.
     *
     * @param array{date: string, chamber: \OpenAustralia\TWFY\NswImport\NswChamber, draft: bool, pdf: string} $day
     *   The day's details.
     * @param list<string> $written
     *   The gids the load wrote.
     */
    private function removeStale(array $day, array $written): int {
        $stale = Hansard::onDay($day['chamber']->value, $day['date'])
          ->whereNotIn('gid', $written)
          ->pluck('epobject_id');
        foreach ($stale->chunk(500) as $ids) {
            Hansard::whereIn('epobject_id', $ids)->delete();
            Epobject::whereIn('epobject_id', $ids)->delete();
        }
        return $stale->count();
    }

    /**
     * Reads the day's fragments in the order the table of contents lists them.
     *
     * @return array{array<int, array<string, mixed>>, int}
     *   The parsed fragments, each at its topic's position in the table of contents (from 1), and how many the
     *   table of contents lists that were not saved. A topic keeps its position when an earlier one is missing, so
     *   its items keep their gids when that one is saved later.
     */
    private function fragments(string $directory): array {
        $fragments = [];
        $missing = 0;
        foreach ($this->topics($directory . '/toc.xml') as $index => $topic) {
            $path = $directory . '/fragments/' . $topic['uid'] . '.xml';
            if (!is_file($path)) {
                $missing++;
                continue;
            }
            $fragment = $this->parser->parse((string) file_get_contents($path));
            $fragment['proceeding'] = $fragment['proceeding'] !== '' ? $fragment['proceeding'] : $topic['proceeding'];
            $fragments[$index + 1] = $fragment;
        }
        return [$fragments, $missing];
    }

    /**
     * Makes sure every speaker in the fragments has a member row.
     *
     * @param array<int, array<string, mixed>> $fragments
     *   The parsed fragments.
     * @param array{date: string, chamber: \OpenAustralia\TWFY\NswImport\NswChamber, draft: bool, pdf: string} $day
     *   The day's details.
     *
     * @return array<int, int>
     *   Each NSW member ID's member_id.
     */
    private function ensureMembers(array $fragments, array $day): array {
        $speakers = [];
        foreach ($fragments as $fragment) {
            foreach ($fragment['speakers'] as $id => $speaker) {
                $speakers[$id]['names'] = array_merge($speakers[$id]['names'] ?? [], $speaker['names']);
                $speakers[$id]['electorate'] = ($speakers[$id]['electorate'] ?? '') ?: $speaker['electorate'];
            }
        }
        $memberIds = [];
        foreach ($speakers as $id => $speaker) {
            $memberIds[$id] = $this->members->ensure($id, $speaker['names'], $speaker['electorate'], $day['chamber'], $day['date']);
        }
        return $memberIds;
    }

    /**
     * Saves one fragment's items, and returns their gids.
     *
     * @param array<string, mixed> $fragment
     *   The parsed fragment.
     * @param int $topic
     *   The topic's place in the day, from 1.
     * @param array{date: string, chamber: \OpenAustralia\TWFY\NswImport\NswChamber, draft: bool, pdf: string} $day
     *   The day's details.
     * @param array<int, int> $memberIds
     *   Each NSW member ID's member_id.
     *
     * @return list<string>
     *   The gids written.
     */
    private function write(array $fragment, int $topic, array $day, array $memberIds): array {
        $gids = [];
        $save = function (string $html, HansardType $type, int $speaker = 0, ?string $time = null) use (&$gids, $topic, $day): int {
            $gids[] = $gid = $day['chamber']->gidPrefix() . $day['date'] . '.' . $topic . '.' . (count($gids) + 1);
            $isHeading = in_array($type, [HansardType::MajorHeading, HansardType::MinorHeading], true);
            return $this->writer->save($html, [
                $gid,
                $type->value,
                $speaker,
                $day['chamber']->value,
                0,
                $type === HansardType::MajorHeading ? 0 : $this->section,
                $isHeading ? 0 : $this->subsection,
                ++$this->hpos,
                $day['date'],
                $time,
                self::PDF_URL . $day['pdf'],
                $day['draft'] ? 1 : 0,
            ]);
        };

        $proceeding = htmlspecialchars($fragment['proceeding'] !== '' ? $fragment['proceeding'] : 'Proceedings', ENT_NOQUOTES | ENT_SUBSTITUTE);
        if ($this->isNewProceeding($proceeding)) {
            $this->section = $this->subsection = $save($proceeding, HansardType::MajorHeading);
        }
        foreach ($fragment['items'] as $item) {
            match ($item['kind']) {
                'minor' => $this->subsection = $save($item['html'], HansardType::MinorHeading),
                'procedural' => $save($item['html'], HansardType::Procedural),
                default => $this->saveSpeech($save, $item, $memberIds),
            };
        }
        return $gids;
    }

    /**
     * Saves a speech, with its speaker's member_id, or with the name printed when the markup gave no member.
     *
     * @param \Closure $save
     *   Saves an item.
     * @param array<string, mixed> $item
     *   The speech.
     * @param array<int, int> $memberIds
     *   Each NSW member ID's member_id.
     */
    private function saveSpeech(\Closure $save, array $item, array $memberIds): void {
        $speaker = $item['speaker'] === null ? 0 : $memberIds[$item['speaker']];
        $html = $speaker === 0
          ? '<p class="unknownspeaker">' . htmlspecialchars($item['speakername'], ENT_NOQUOTES | ENT_SUBSTITUTE) . ':</p> ' . $item['html']
          : $item['html'];
        $save($html, HansardType::Speech, $speaker, $item['time']);
    }

    /**
     * Whether a proceeding is not the one of the last topic written.
     */
    private function isNewProceeding(string $proceeding): bool {
        $new = $proceeding !== $this->proceeding;
        $this->proceeding = $proceeding;
        return $new;
    }

    /**
     * The topics in a day's table of contents, in order, with the proceeding each belongs to.
     *
     * @return list<array{uid: string, proceeding: string}>
     *   The topics.
     */
    private function topics(string $path): array {
        $xpath = new \DOMXPath(Xml::load($path, true));
        $topics = [];
        foreach ($xpath->query('//proceeding') as $proceeding) {
            $name = trim((string) $xpath->evaluate('string(proceedinginfo/text)', $proceeding));
            foreach ($xpath->query('topic[@uid]', $proceeding) as $topic) {
                $topics[] = ['uid' => $topic->getAttribute('uid'), 'proceeding' => $name];
            }
        }
        return $topics;
    }

}
