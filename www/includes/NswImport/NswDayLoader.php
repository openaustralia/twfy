<?php

namespace OpenAustralia\TWFY\NswImport;

use OpenAustralia\TWFY\Enums\HansardType;
use OpenAustralia\TWFY\Enums\State;
use OpenAustralia\TWFY\Models\Epobject;
use OpenAustralia\TWFY\Models\Hansard;
use OpenAustralia\TWFY\States\StateMembers;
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
     * @param \OpenAustralia\TWFY\States\StateMembers $members
     *   Makes member rows for speakers.
     * @param \OpenAustralia\TWFY\NswImport\NswFragmentParser $parser
     *   Reads the fragments.
     */
    public function __construct(
      private readonly HansardRowWriter $writer,
      private readonly StateMembers $members = new StateMembers(State::NewSouthWales),
      private readonly NswFragmentParser $parser = new NswFragmentParser(),
    ) {
    }

    /**
     * Loads a day.
     *
     * @param string $directory
     *   The day's folder, holding event.json, toc.xml and fragments/.
     *
     * @return array{items: int, members: int, missing: int, removed: int, unlisted: array<int, string>}
     *   How many items and members were written, how many fragments the table of contents lists that were not
     *   saved, how many items stored for the day by an earlier load this one no longer has, and the speakers who were not
     *   in the database yet, by NSW ID, with the name the Hansard printed.
     *
     *   Those old items are deleted, so a day is replaced as a whole, unless a topic's fragment was not saved or
     *   nothing was written, when nothing is deleted. Call this inside a transaction, so nobody sees the day half
     *   replaced and a failure changes nothing.
     */
    public function load(string $directory): array {
        $day = NswDay::fromDirectory($directory);
        [$fragments, $missing] = $this->fragments($directory);
        [$memberIds, $unlisted] = $this->ensureMembers($fragments, $day);

        $this->section = $this->subsection = $this->hpos = 0;
        $this->proceeding = null;
        $written = [];
        foreach ($fragments as $position => $fragment) {
            array_push($written, ...$this->write($fragment, $position, $day, $memberIds));
        }

        // A load that is short of topics must not delete what an earlier, fuller load stored for them.
        $removed = $missing === 0 && $written !== [] ? $this->removeStale($day, $written) : 0;

        return ['items' => count($written), 'members' => count(array_filter($memberIds)), 'missing' => $missing, 'removed' => $removed, 'unlisted' => $unlisted];
    }

    /**
     * Deletes the day's stored items that a load did not write, and returns how many.
     *
     * @param \OpenAustralia\TWFY\NswImport\NswDay $day
     *   The day's details.
     * @param list<string> $written
     *   The gids the load wrote.
     */
    private function removeStale(NswDay $day, array $written): int {
        $stale = Hansard::onDay($day->chamber->value, $day->date)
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
     * @param \OpenAustralia\TWFY\NswImport\NswDay $day
     *   The day's details.
     *
     * @return array{array<int, int>, array<int, string>}
     *   Each NSW member ID's member_id, and the speakers who were not in the database and so got a row made from the
     *   Hansard, by NSW ID, with the name it printed.
     */
    private function ensureMembers(array $fragments, NswDay $day): array {
        $speakers = [];
        foreach ($fragments as $fragment) {
            foreach ($fragment['speakers'] as $id => $speaker) {
                $speakers[$id]['names'] = array_merge($speakers[$id]['names'] ?? [], $speaker['names']);
                $speakers[$id]['electorate'] = ($speakers[$id]['electorate'] ?? '') ?: $speaker['electorate'];
            }
        }
        $memberIds = $unlisted = [];
        foreach ($speakers as $id => $speaker) {
            $people = array_values(array_filter($speaker['names'], fn (string $name): bool => !NswName::isRole($name)));
            usort($people, fn (string $a, string $b): int => str_word_count($b) <=> str_word_count($a));
            if (!$this->members->covers($id, $day->date)) {
                $unlisted[$id] = $this->printedName($people, $speaker['names']);
            }
            $stored = StateMembers::storedPersonId(State::NewSouthWales, $id) !== null;
            // An office such as "The PRESIDENT" is no one's name, so a speaker known only by one gets no row of their own.
            $memberIds[$id] = !$stored && $people === []
              ? 0
              : $this->members->ensure($id, NswName::parse($people[0] ?? ''), $speaker['electorate'], $day->chamber, $day->date);
        }
        return [$memberIds, $unlisted];
    }

    /**
     * The name the Hansard printed for a speaker: the fullest person's name, or else the office.
     *
     * @param list<string> $people
     *   The person's names printed, fullest first.
     * @param list<string> $names
     *   Every name printed, offices included.
     */
    private function printedName(array $people, array $names): string {
        if ($people === []) {
            $office = $names[0] ?? '';
            return $office === '' ? 'Unknown' : mb_convert_case(mb_strtolower($office), MB_CASE_TITLE);
        }
        $name = NswName::parse($people[0]);
        return implode(' ', array_filter([$name['title'], $name['first'], $name['last']], fn (string $part): bool => $part !== ''));
    }

    /**
     * Saves one fragment's items, and returns their gids.
     *
     * @param array<string, mixed> $fragment
     *   The parsed fragment.
     * @param int $topic
     *   The topic's place in the day, from 1.
     * @param \OpenAustralia\TWFY\NswImport\NswDay $day
     *   The day's details.
     * @param array<int, int> $memberIds
     *   Each NSW member ID's member_id.
     *
     * @return list<string>
     *   The gids written.
     */
    private function write(array $fragment, int $topic, NswDay $day, array $memberIds): array {
        $gids = [];
        $save = function (string $html, HansardType $type, int $speaker = 0, ?string $time = null) use (&$gids, $topic, $day): int {
            $gids[] = $gid = $day->chamber->gidPrefix() . $day->date . '.' . $topic . '.' . (count($gids) + 1);
            $isHeading = in_array($type, [HansardType::MajorHeading, HansardType::MinorHeading], true);
            return $this->writer->save($html, [
                $gid,
                $type->value,
                $speaker,
                $day->chamber->value,
                0,
                $type === HansardType::MajorHeading ? 0 : $this->section,
                $isHeading ? 0 : $this->subsection,
                ++$this->hpos,
                $day->date,
                $time,
                self::PDF_URL . $day->pdf,
                $day->draft ? 1 : 0,
            ]);
        };

        $proceeding = NswFragmentParser::escape($fragment['proceeding'] !== '' ? $fragment['proceeding'] : 'Proceedings');
        // A topic with no heading of its own must not sit under the previous topic's heading.
        $this->subsection = $this->section;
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
          ? '<p class="unknownspeaker">' . NswFragmentParser::escape($item['speakername']) . ':</p> ' . $item['html']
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
