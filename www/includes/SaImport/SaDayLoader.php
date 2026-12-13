<?php

namespace OpenAustralia\TWFY\SaImport;

use OpenAustralia\TWFY\Enums\HansardType;
use OpenAustralia\TWFY\Enums\State;
use OpenAustralia\TWFY\Models\Epobject;
use OpenAustralia\TWFY\Models\Hansard;
use OpenAustralia\TWFY\States\StateImportException;
use OpenAustralia\TWFY\States\StateMembers;
use OpenAustralia\TWFY\XmlImport\HansardRowWriter;

/**
 * Loads one South Australian sitting day for one chamber, from the folder fetch-sa.rb saved, into the hansard and
 * epobject tables.
 *
 * Each subject is a topic under its proceeding. Gids are the chamber's prefix, the date, the subject's index and the
 * item's place in the subject, so loading a day again updates the rows it made before.
 */
class SaDayLoader {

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
     * @param \OpenAustralia\TWFY\SaImport\SaSubjectParser $parser
     *   Reads the subjects.
     */
    public function __construct(
      private readonly HansardRowWriter $writer,
      private readonly StateMembers $members = new StateMembers(State::SouthAustralia),
      private readonly SaSubjectParser $parser = new SaSubjectParser(),
    ) {
    }

    /**
     * Loads a day.
     *
     * @param string $directory
     *   The day's folder, holding event.json, toc.json and subjects/.
     *
     * @return array{items: int, members: int, missing: int, removed: int, unlisted: array<int, string>}
     *   How many items and members were written, how many subjects the table of contents lists that were not saved,
     *   how many items stored for the day by an earlier load this one no longer has, and the speakers who were not in
     *   the members files for the day, by member number, with the name the Hansard printed.
     *
     *   Those old items are deleted, so a day is replaced as a whole, unless a subject was not saved or nothing was
     *   written, when nothing is deleted. Call this inside a transaction, so nobody sees the day half replaced and a
     *   failure changes nothing.
     */
    public function load(string $directory): array {
        $day = SaDay::fromDirectory($directory);
        [$subjects, $missing] = $this->subjects($directory);
        $draft = in_array(true, array_column($subjects, 'draft'), true);
        [$memberIds, $unlisted] = $this->ensureMembers($subjects, $day);

        $this->section = $this->subsection = $this->hpos = 0;
        $this->proceeding = null;
        $written = [];
        foreach ($subjects as $index => $subject) {
            array_push($written, ...$this->write($subject, $index, $day, $draft, $memberIds));
        }

        // A load that is short of subjects must not delete what an earlier, fuller load stored for them.
        $removed = $missing === 0 && $written !== [] ? $this->removeStale($day, $written) : 0;

        return ['items' => count($written), 'members' => count(array_filter($memberIds)), 'missing' => $missing, 'removed' => $removed, 'unlisted' => $unlisted];
    }

    /**
     * Reads the day's subjects in the order its table of contents lists them.
     *
     * @return array{array<int, array<string, mixed>>, int}
     *   The parsed subjects by their index, and how many the table of contents lists that were not saved.
     */
    private function subjects(string $directory): array {
        $toc = json_decode((string) file_get_contents($directory . '/toc.json'), true, 512, JSON_THROW_ON_ERROR);
        $indices = $this->indices($toc);
        if ($indices === []) {
            throw new StateImportException("The day's table of contents lists no subjects");
        }
        $subjects = [];
        $missing = 0;
        foreach ($indices as $index) {
            $path = "$directory/subjects/$index.xml";
            if (!is_file($path)) {
                $missing++;
                continue;
            }
            try {
                $subjects[$index] = $this->parser->parse((string) file_get_contents($path));
            } catch (\InvalidArgumentException $e) {
                throw new StateImportException("Subject $index: " . $e->getMessage(), 0, $e);
            }
        }
        return [$subjects, $missing];
    }

    /**
     * The subjects' indices, in the table of contents' order.
     *
     * @return list<int>
     *   The indices, each once.
     */
    private function indices(mixed $node): array {
        if (!is_array($node)) {
            return [];
        }
        $indices = ($node['type'] ?? null) === 'subject' && is_int($node['index'] ?? null) ? [$node['index']] : [];
        foreach ($node as $value) {
            array_push($indices, ...$this->indices($value));
        }
        return array_values(array_unique($indices));
    }

    /**
     * Makes sure every numbered speaker has a member row.
     *
     * @param array<int, array<string, mixed>> $subjects
     *   The parsed subjects.
     * @param \OpenAustralia\TWFY\SaImport\SaDay $day
     *   The day's details.
     *
     * @return array{array<int, int>, array<int, string>}
     *   Each member number's member_id, and the speakers the members files did not cover for the day, by member
     *   number, with the name the Hansard printed.
     */
    private function ensureMembers(array $subjects, SaDay $day): array {
        $speakers = [];
        foreach ($subjects as $subject) {
            foreach ($subject['speakers'] as $id => $speaker) {
                $speakers[$id]['names'] = array_merge($speakers[$id]['names'] ?? [], $speaker['names']);
                $speakers[$id]['electorate'] = ($speakers[$id]['electorate'] ?? '') ?: $speaker['electorate'];
            }
        }
        $memberIds = $unlisted = [];
        foreach ($speakers as $id => $speaker) {
            $names = $speaker['names'];
            usort($names, fn (string $a, string $b): int => mb_strlen($b) <=> mb_strlen($a));
            if (!$this->members->covers($id, $day->date)) {
                $unlisted[$id] = $names[0] ?? '';
            }
            $memberIds[$id] = $this->members->ensure($id, SaName::parse($names[0] ?? ''), $speaker['electorate'], $day->chamber, $day->date);
        }
        return [$memberIds, $unlisted];
    }

    /**
     * Deletes the day's stored items that a load did not write, and returns how many.
     *
     * @param \OpenAustralia\TWFY\SaImport\SaDay $day
     *   The day's details.
     * @param list<string> $written
     *   The gids the load wrote.
     */
    private function removeStale(SaDay $day, array $written): int {
        $stale = Hansard::onDay($day->chamber->major(), $day->date)
          ->whereNotIn('gid', $written)
          ->pluck('epobject_id');
        foreach ($stale->chunk(500) as $ids) {
            Hansard::whereIn('epobject_id', $ids)->delete();
            Epobject::whereIn('epobject_id', $ids)->delete();
        }
        return $stale->count();
    }

    /**
     * Saves one subject's items, and returns their gids.
     *
     * @param array<string, mixed> $subject
     *   The parsed subject.
     * @param int $index
     *   The subject's index in the day.
     * @param \OpenAustralia\TWFY\SaImport\SaDay $day
     *   The day's details.
     * @param bool $draft
     *   Whether the day is not published in its final form yet.
     * @param array<int, int> $memberIds
     *   Each member number's member_id.
     *
     * @return list<string>
     *   The gids written.
     */
    private function write(array $subject, int $index, SaDay $day, bool $draft, array $memberIds): array {
        $gids = [];
        $save = function (string $html, HansardType $type, int $speaker = 0, ?string $time = null) use (&$gids, $index, $day, $draft): int {
            $gids[] = $gid = $day->chamber->gidPrefix() . $day->date . '.' . $index . '.' . (count($gids) + 1);
            $isHeading = in_array($type, [HansardType::MajorHeading, HansardType::MinorHeading], true);
            return $this->writer->save($html, [
                $gid,
                $type->value,
                $speaker,
                $day->chamber->major(),
                0,
                $type === HansardType::MajorHeading ? 0 : $this->section,
                $isHeading ? 0 : $this->subsection,
                ++$this->hpos,
                $day->date,
                $time,
                $day->pdf,
                $draft ? 1 : 0,
            ]);
        };

        $this->writeHeadings($subject, $save);
        foreach ($subject['items'] as $item) {
            if ($item['kind'] === 'procedural') {
                $save($item['html'], HansardType::Procedural);
            } else {
                $speaker = $memberIds[$item['speaker'] ?? 0] ?? 0;
                $save($this->speechHtml($item, $speaker), HansardType::Speech, $speaker, $item['time']);
            }
        }
        return $gids;
    }

    /**
     * Saves the proceeding's heading when the subject starts a new one, and the subject's own heading.
     *
     * @param array<string, mixed> $subject
     *   The parsed subject.
     * @param \Closure $save
     *   Saves an item of the subject, as write() does.
     */
    private function writeHeadings(array $subject, \Closure $save): void {
        $proceeding = SaSubjectParser::escape($subject['proceeding'] !== '' ? $subject['proceeding'] : 'Proceedings');
        if ($proceeding !== $this->proceeding) {
            $this->proceeding = $proceeding;
            $this->section = $this->subsection = $save($proceeding, HansardType::MajorHeading);
        }
        $heading = SaSubjectParser::escape($subject['subject']);
        // A subject named as its proceeding, such as "Commencement", needs no heading of its own.
        $this->subsection = $heading !== '' && $heading !== $proceeding ? $save($heading, HansardType::MinorHeading) : $this->section;
    }

    /**
     * A speech's stored text, which names the speaker the Hansard printed when they are not in the members files.
     *
     * @param array<string, mixed> $item
     *   The speech.
     * @param int $speaker
     *   The speaker's member_id, or 0 when they have none.
     */
    private function speechHtml(array $item, int $speaker): string {
        if ($speaker !== 0 || $item['speakername'] === '') {
            return $item['html'];
        }
        return '<p class="unknownspeaker">' . SaSubjectParser::escape($item['speakername']) . ':</p> ' . $item['html'];
    }

}
