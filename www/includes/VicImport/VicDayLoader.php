<?php

namespace OpenAustralia\TWFY\VicImport;

use OpenAustralia\TWFY\Enums\HansardType;
use OpenAustralia\TWFY\Enums\State;
use OpenAustralia\TWFY\Models\Epobject;
use OpenAustralia\TWFY\Models\Hansard;
use OpenAustralia\TWFY\States\StateImportException;
use OpenAustralia\TWFY\States\StateMembers;
use OpenAustralia\TWFY\XmlImport\HansardRowWriter;

/**
 * Loads one Victorian sitting day for one chamber, from the folder fetch-vic.rb saved, into the hansard and epobject
 * tables.
 *
 * Gids are the chamber's prefix, the date, the page's place in the day and the item's place in the page, so loading
 * a day again updates the rows it made before, and the State parliaments pages show each page as a topic.
 */
class VicDayLoader {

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
     * @param \OpenAustralia\TWFY\VicImport\VicPageParser $parser
     *   Reads the pages.
     */
    public function __construct(
      private readonly HansardRowWriter $writer,
      private readonly StateMembers $members = new StateMembers(State::Victoria),
      private readonly VicPageParser $parser = new VicPageParser(),
    ) {
    }

    /**
     * Loads a day.
     *
     * @param string $directory
     *   The day's folder, holding event.json and pages/.
     *
     * @return array{items: int, members: int, missing: int, removed: int, unlisted: array<int, string>}
     *   How many items and members were written, how many pages the table of contents lists that were not saved, how
     *   many items stored for the day by an earlier load this one no longer has, and the speakers who were not in the
     *   members files for the day, by member number, with the name the Hansard printed.
     *
     *   Those old items are deleted, so a day is replaced as a whole, unless a page was not saved or nothing was
     *   written, when nothing is deleted. Call this inside a transaction, so nobody sees the day half replaced and a
     *   failure changes nothing.
     */
    public function load(string $directory): array {
        $day = VicDay::fromDirectory($directory);
        [$pages, $missing, $proof] = $this->pages($directory, $day);
        $draft = $day->draft || $proof;
        [$memberIds, $unlisted] = $this->ensureMembers($pages, $day);
        $byName = $this->numbersByName($pages);

        $this->section = $this->subsection = $this->hpos = 0;
        $this->proceeding = null;
        $written = [];
        foreach ($pages as $position => $page) {
            array_push($written, ...$this->write($page, $position, $day, $draft, $memberIds, $byName));
        }

        // A load that is short of pages must not delete what an earlier, fuller load stored for them.
        $removed = $missing === 0 && $written !== [] ? $this->removeStale($day, $written) : 0;

        return ['items' => count($written), 'members' => count(array_filter($memberIds)), 'missing' => $missing, 'removed' => $removed, 'unlisted' => $unlisted];
    }

    /**
     * Reads the day's pages in the order its table of contents lists them.
     *
     * @return array{array<int, array<string, mixed>>, int, bool}
     *   The parsed pages, each at its place in the table of contents (from 1), how many the table of contents lists
     *   that were not saved, and whether any page says it is a proof. A page keeps its place when an earlier one is
     *   missing, so its items keep their gids when that one is saved later.
     */
    private function pages(string $directory, VicDay $day): array {
        $first = $this->read($directory, $day->firstPage) ?? throw new StateImportException("The day's first page, {$day->firstPage}, was not saved");
        $contents = $this->parser->contents($first);
        if ($contents === []) {
            throw new StateImportException("The day's first page has no table of contents");
        }
        $pages = [];
        $missing = 0;
        $proof = false;
        foreach ($contents as $index => $entry) {
            $html = $entry['id'] === $day->firstPage ? $first : $this->read($directory, $entry['id']);
            if ($html === null) {
                $missing++;
                continue;
            }
            $page = $this->parser->parse($html);
            $page['proceeding'] = $page['proceeding'] !== '' ? $page['proceeding'] : $entry['proceeding'];
            $proof = $proof || $this->parser->isProof($html);
            $pages[$index + 1] = $page;
        }
        return [$pages, $missing, $proof];
    }

    /**
     * A saved page, unzipped, or null when it was not saved.
     */
    private function read(string $directory, string $id): ?string {
        $path = "$directory/pages/$id.html.gz";
        if (!is_file($path)) {
            return null;
        }
        $html = gzdecode((string) file_get_contents($path));
        return $html === false ? throw new StateImportException("$path is not gzipped") : $html;
    }

    /**
     * Makes sure every numbered speaker has a member row.
     *
     * @param array<int, array<string, mixed>> $pages
     *   The parsed pages.
     * @param \OpenAustralia\TWFY\VicImport\VicDay $day
     *   The day's details.
     *
     * @return array{array<int, int>, array<int, string>}
     *   Each member number's member_id, 0 for an office with no row, and the speakers the members files did not cover
     *   for the day, by member number, with the name the Hansard printed.
     */
    private function ensureMembers(array $pages, VicDay $day): array {
        $speakers = [];
        foreach ($pages as $page) {
            foreach ($page['speakers'] as $id => $speaker) {
                $speakers[$id]['names'] = array_merge($speakers[$id]['names'] ?? [], $speaker['names']);
                $speakers[$id]['electorate'] = ($speakers[$id]['electorate'] ?? '') ?: $speaker['electorate'];
            }
        }
        $memberIds = $unlisted = [];
        foreach ($speakers as $id => $speaker) {
            $people = array_values(array_filter($speaker['names'], fn (string $name): bool => !VicName::isOffice($name)));
            usort($people, fn (string $a, string $b): int => mb_strlen($b) <=> mb_strlen($a));
            if (!$this->members->covers($id, $day->date)) {
                $unlisted[$id] = $people[0] ?? $speaker['names'][0] ?? '';
            }
            $stored = StateMembers::storedPersonId(State::Victoria, $id) !== null;
            // An office such as "The SPEAKER" is no one's name, so a speaker known only by one gets no row of their own.
            $memberIds[$id] = !$stored && $people === []
              ? 0
              : $this->members->ensure($id, VicName::parse($people[0] ?? ''), $speaker['electorate'], $day->chamber, $day->date);
        }
        return [$memberIds, $unlisted];
    }

    /**
     * Each numbered speaker's printed name, so a speech that gives a name but no number finds the speaker.
     *
     * @param array<int, array<string, mixed>> $pages
     *   The parsed pages.
     *
     * @return array<string, int>
     *   Member numbers, by name in lower case. A name two speakers share is left out.
     */
    private function numbersByName(array $pages): array {
        $byName = [];
        foreach ($pages as $page) {
            foreach ($page['speakers'] as $id => $speaker) {
                foreach ($speaker['names'] as $name) {
                    $key = mb_strtolower($name);
                    $byName[$key] = isset($byName[$key]) && $byName[$key] !== $id ? -1 : $id;
                }
            }
        }
        return array_filter($byName, fn (int $id): bool => $id > 0);
    }

    /**
     * Deletes the day's stored items that a load did not write, and returns how many.
     *
     * @param \OpenAustralia\TWFY\VicImport\VicDay $day
     *   The day's details.
     * @param list<string> $written
     *   The gids the load wrote.
     */
    private function removeStale(VicDay $day, array $written): int {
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
     * Saves one page's items, and returns their gids.
     *
     * @param array<string, mixed> $page
     *   The parsed page.
     * @param int $topic
     *   The page's place in the day, from 1.
     * @param \OpenAustralia\TWFY\VicImport\VicDay $day
     *   The day's details.
     * @param bool $draft
     *   Whether the day is still a proof.
     * @param array<int, int> $memberIds
     *   Each member number's member_id.
     * @param array<string, int> $byName
     *   Member numbers by printed name, in lower case.
     *
     * @return list<string>
     *   The gids written.
     */
    private function write(array $page, int $topic, VicDay $day, bool $draft, array $memberIds, array $byName): array {
        $gids = [];
        $save = function (string $html, HansardType $type, int $speaker = 0, ?string $time = null) use (&$gids, $topic, $day, $draft): int {
            $gids[] = $gid = $day->chamber->gidPrefix() . $day->date . '.' . $topic . '.' . (count($gids) + 1);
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

        $proceeding = VicPageParser::escape($page['proceeding'] !== '' ? $page['proceeding'] : 'Proceedings');
        if ($proceeding !== $this->proceeding) {
            $this->proceeding = $proceeding;
            $this->section = $this->subsection = $save($proceeding, HansardType::MajorHeading);
        }
        foreach ($page['items'] as $item) {
            if ($item['html'] === '') {
                continue;
            }
            match ($item['kind']) {
                'minor' => $this->subsection = $save($item['html'], HansardType::MinorHeading),
                'procedural' => $save($item['html'], HansardType::Procedural),
                default => $this->saveSpeech($save, $item, $memberIds, $byName),
            };
        }
        return $gids;
    }

    /**
     * Saves a speech, with its speaker's member_id, or with the name printed when the page gave no member.
     *
     * @param \Closure $save
     *   Saves an item.
     * @param array<string, mixed> $item
     *   The speech.
     * @param array<int, int> $memberIds
     *   Each member number's member_id.
     * @param array<string, int> $byName
     *   Member numbers by printed name, in lower case.
     */
    private function saveSpeech(\Closure $save, array $item, array $memberIds, array $byName): void {
        $number = $item['speaker'] ?? $byName[mb_strtolower($item['speakername'])] ?? null;
        $speaker = $number === null ? 0 : ($memberIds[$number] ?? 0);
        $html = $speaker === 0 && $item['speakername'] !== ''
          ? '<p class="unknownspeaker">' . VicPageParser::escape($item['speakername']) . ':</p> ' . $item['html']
          : $item['html'];
        $save($html, HansardType::Speech, $speaker, $item['time']);
    }

}
