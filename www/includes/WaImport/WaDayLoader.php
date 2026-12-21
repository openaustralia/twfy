<?php

namespace OpenAustralia\TWFY\WaImport;

use OpenAustralia\TWFY\Enums\HansardType;
use OpenAustralia\TWFY\Enums\State;
use OpenAustralia\TWFY\Models\Epobject;
use OpenAustralia\TWFY\Models\Hansard;
use OpenAustralia\TWFY\Models\Member;
use OpenAustralia\TWFY\SaImport\SaSubjectParser;
use OpenAustralia\TWFY\States\StateImportException;
use OpenAustralia\TWFY\States\StateMembers;
use OpenAustralia\TWFY\XmlImport\HansardRowWriter;

/**
 * Loads one Western Australian sitting day for one chamber, from the folder fetch-wa.rb saved, into the hansard and
 * epobject tables.
 *
 * The day's XML has the same subjects, talkers and text as South Australia's Hansard API, all in one document, so
 * each subject is read as South Australia's are and becomes a topic under its proceeding. Gids are the chamber's
 * prefix, the date, the subject's place in the day and the item's place in the subject, so loading a day again
 * updates the rows it made before.
 *
 * A talker's referenceid is usually their number in the Parliamentary Library's Biographical Register, which the
 * members files use too, but not always: members elected more recently have the Hansard system's own id there, and a
 * few numbers belong to someone else in the register. So a speech goes to a member the files have sitting in the
 * chamber that day only when the number is theirs and the printed name has their surname, or else when the printed
 * name is the name of exactly one of them. Anyone else is shown with the name the Hansard printed, and reported, and
 * no member row is made from the Hansard.
 */
class WaDayLoader {

    /**
     * Names in daily PDFs that the short current member names cannot resolve.
     * The WA Biographical Register lists the given names and nicknames under
     * these viewMemberFMID numbers, except for Meredith Jane Hammat's middle
     * name, given in the inaugural speech. Entry 100060 changed names in 2025.
     */
    private const PRINTED_NAMES = [
        'a.d. buti' => 640,
        'r.h. cook' => 900,
        'd.j. kelly' => 2690,
        'r.s. love' => 3050,
        's.f. mcgurk' => 3390,
        'd.r. michael' => 6630,
        "l.m. o'malley" => 6660,
        'd.t. punch' => 6670,
        'm.j. folkard' => 6680,
        'j.n. carey' => 6810,
        'p.j. rundle' => 6830,
        't.j. healy' => 6840,
        's.e. winton' => 6860,
        'sue ellery' => 7190,
        'k.e. giddens' => 7680,
        'j.l. hanns' => 7720,
        'm.j. hammat' => 7790,
        's.n. aubrey' => 7820,
        'rick mazza' => 100450,
        'ben dawkins' => 100060,
        'benjamin dawkins' => 100060,
        'benjamin letts dawkins' => 100060,
        'aussie trump' => 100060,
    ];

    /**
     * Where the next item goes: the ids of the heading it is under, its place in the day, and the last proceeding.
     */
    private int $section = 0;

    private int $subsection = 0;

    private int $hpos = 0;

    private ?string $proceeding = null;

    /**
     * Titles the Hansard prints before a name, which the members files keep apart from it.
     */
    private const TITLES = '/^(?:(?:the\s+)?hon\.?|mr|mrs|ms|miss|dr|prof|sir|dame)\s+/u';

    /**
     * What questions and answers print after a name.
     */
    private const AFTER_NAME = '/ (?:to the .*|replied|asked .*|gave notice .*)$/u';

    /**
     * Creates the loader.
     *
     * @param \OpenAustralia\TWFY\XmlImport\HansardRowWriter $writer
     *   Saves each item.
     * @param \OpenAustralia\TWFY\SaImport\SaSubjectParser $parser
     *   Reads the subjects.
     */
    public function __construct(
      private readonly HansardRowWriter $writer,
      private readonly SaSubjectParser $parser = new SaSubjectParser('referenceid'),
    ) {
    }

    /**
     * Loads a day.
     *
     * @param string $directory
     *   The day's folder, holding event.json and day.xml.
     *
     * @return array{items: int, members: int, removed: int, unmatched: list<string>}
     *   How many items were written, how many members spoke, how many items stored for the day by an earlier load this
     *   one no longer has, and each member who spoke but matched no one in the members files, as the Hansard printed
     *   their name, with their number if it gave one.
     *
     *   Those old items are deleted, so a day is replaced as a whole, unless nothing was written. Call this inside a
     *   transaction, so nobody sees the day half replaced and a failure changes nothing.
     */
    public function load(string $directory): array {
        $day = WaDay::fromDirectory($directory);
        $subjects = $this->subjects($directory, $day);
        [$speakers, $unmatched] = $this->matchSpeakers($subjects, $day);

        $this->section = $this->subsection = $this->hpos = 0;
        $this->proceeding = null;
        $written = [];
        foreach ($subjects as $index => $subject) {
            array_push($written, ...$this->write($subject, $index, $day, $speakers));
        }

        $removed = $written !== [] ? $this->removeStale($day, $written) : 0;

        return ['items' => count($written), 'members' => count(array_unique($speakers)), 'removed' => $removed, 'unmatched' => $unmatched];
    }

    /**
     * Reads the day's subjects in order.
     *
     * Text, talkers and divisions that sit in a proceeding outside any subject, such as a division at the end of a
     * motion, are read as a subject of their own with no name, where they come, so they show under the proceeding.
     *
     * @return array<int, array<string, mixed>>
     *   The parsed subjects by their place in the day, from 1, leaving out any with nothing to show.
     */
    private function subjects(string $directory, WaDay $day): array {
        $document = new \DOMDocument();
        $xml = (string) @file_get_contents($directory . '/day.xml');
        if ($xml === '' || !$document->loadXML($xml, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING)) {
            throw new StateImportException('The day is not XML');
        }
        $xpath = new \DOMXPath($document);
        $date = substr($xpath->evaluate('string(/hansard/header/date/@date)'), 0, 10);
        $house = SaSubjectParser::squeeze($xpath->evaluate('string(/hansard/header/house)'));
        if ($date !== $day->date || $house !== $day->chamber->apiName()) {
            throw new StateImportException('The XML date or house does not match the sitting calendar');
        }
        $draft = SaSubjectParser::squeeze($xpath->evaluate('string(/hansard/header/reviewStage)')) !== 'published';
        if ($draft && Hansard::onDay($day->chamber->major(), $day->date)->where('proof', false)->exists()) {
            throw new StateImportException('Refusing to replace published Hansard with a proof');
        }
        $subjects = [];
        foreach ($xpath->query('/hansard/proceeding') as $proceeding) {
            $name = SaSubjectParser::squeeze($xpath->evaluate('string(name)', $proceeding));
            foreach ($this->groups($proceeding) as $group) {
                $subject = $this->parser->parseSubject($group, $name, $draft);
                if ($subject['items'] !== [] || $subject['subject'] !== '') {
                    $subjects[count($subjects) + 1] = $subject;
                }
            }
        }
        if (!array_filter(array_column($subjects, 'items'))) {
            throw new StateImportException('The day has no subjects');
        }
        return $subjects;
    }

    /**
     * A proceeding's subjects in order, with each run of what sits between them gathered into a subject of its own.
     *
     * @return list<\DOMElement>
     *   The subjects.
     */
    private function groups(\DOMNode $proceeding): array {
        $groups = [];
        $loose = null;
        foreach (iterator_to_array($proceeding->childNodes) as $node) {
            if (!$node instanceof \DOMElement || $node->tagName === 'name') {
                continue;
            }
            if ($node->tagName === 'subject') {
                $groups[] = $node;
                $loose = null;
                continue;
            }
            if ($loose === null) {
                $loose = $groups[] = $proceeding->ownerDocument->createElement('subject');
            }
            $loose->appendChild($node->cloneNode(true));
        }
        return $groups;
    }

    /**
     * Matches each member who spoke to their member_id, as the class comment says.
     *
     * @param array<int, array<string, mixed>> $subjects
     *   The parsed subjects.
     * @param \OpenAustralia\TWFY\WaImport\WaDay $day
     *   The day's details.
     *
     * @return array{array<string, int>, list<string>}
     *   The member_id of each speaker matched, by speakerKey(), and each speaker who matched no one.
     */
    private function matchSpeakers(array $subjects, WaDay $day): array {
        $offset = State::WesternAustralia->idOffset();
        $sitting = Member::query()
          ->where('house', $day->chamber->number())
          ->whereBetween('member_id', [$offset, $offset + 999999])
          ->coveringDate($day->date)
          ->get(['member_id', 'first_name', 'last_name'])
          ->keyBy(fn (Member $row): int => StateMembers::stateIdOfMember(State::WesternAustralia, $row->member_id));

        $speakers = $unmatched = [];
        foreach ($subjects as $subject) {
            foreach ($subject['items'] as $item) {
                $key = self::speakerKey($item);
                if ($item['kind'] !== 'speech' || !$item['member'] || $item['speakername'] === '' || array_key_exists($key, $speakers)) {
                    continue;
                }
                $printed = self::nameKey($item['speakername']);
                $alias = self::PRINTED_NAMES[$printed] ?? null;
                if ($alias !== null && $sitting->has($alias)) {
                    $speakers[$key] = $sitting->get($alias)->member_id;
                    continue;
                }
                $numbered = $sitting->get($item['speaker'] ?? -1);
                $named = $sitting->filter(fn (Member $row): bool => self::isNamed($printed, $row))->values();
                $speakers[$key] = match (true) {
                    $named->count() === 1 => $named->first()->member_id,
                    $numbered !== null && preg_match('/(^| )' . preg_quote(self::nameKey($numbered->last_name), '/') . '( |$)/u', $printed) === 1 => $numbered->member_id,
                    default => null,
                };
                // An office, such as "The ACTING PRESIDENT", is no one's name, so it is not reported.
                if ($speakers[$key] === null && !str_starts_with($printed, 'the ')) {
                    $unmatched[] = $item['speakername'] . ($item['speaker'] !== null ? " ({$item['speaker']})" : '');
                }
            }
        }
        return [array_filter($speakers), $unmatched];
    }

    /**
     * Whether a printed name, as nameKey() gives it, is a member's: their surname, after their first name, their first
     * given name, or the initials of their given names, as in "v.a. catania".
     */
    private static function isNamed(string $printed, Member $member): bool {
        $last = self::nameKey($member->last_name);
        if ($last === '' || !str_ends_with($printed, ' ' . $last)) {
            return false;
        }
        $given = substr($printed, 0, -strlen($last) - 1);
        $first = self::nameKey($member->first_name);
        if ($given === $first || str_starts_with($first, $given . ' ')) {
            return true;
        }
        if (preg_match('/^(\p{L}\.)+$/u', $given) !== 1) {
            return false;
        }
        $initials = implode('', array_map(fn (string $word): string => mb_substr($word, 0, 1) . '.', explode(' ', $first)));
        return str_starts_with($initials, $given);
    }

    /**
     * What tells one speaker from another within a day: the number the Hansard gave, if any, and the name it printed.
     *
     * @param array<string, mixed> $item
     *   The speech.
     */
    private static function speakerKey(array $item): string {
        return ($item['speaker'] ?? '') . '|' . $item['speakername'];
    }

    /**
     * A name as it is compared: lower case, with no title, one kind of apostrophe, spaces for hyphens, as the Hansard
     * and the register do not always agree on them, single spaces, and without what
     * questions and answers print after it, as in "Hon Sue Ellery replied" or "Mr V.A. Catania to the Premier".
     */
    private static function nameKey(string $name): string {
        $name = mb_strtolower(SaSubjectParser::squeeze(str_replace(['’', '-'], ["'", ' '], $name)));
        $name = (string) preg_replace(self::AFTER_NAME, '', $name);
        while (preg_match(self::TITLES, $name) === 1) {
            $name = (string) preg_replace(self::TITLES, '', $name, 1);
        }
        return $name;
    }

    /**
     * Deletes the day's stored items that a load did not write, and returns how many.
     *
     * @param \OpenAustralia\TWFY\WaImport\WaDay $day
     *   The day's details.
     * @param list<string> $written
     *   The gids the load wrote.
     */
    private function removeStale(WaDay $day, array $written): int {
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
     *   The subject's place in the day.
     * @param \OpenAustralia\TWFY\WaImport\WaDay $day
     *   The day's details.
     * @param array<string, int> $speakers
     *   The member_id of each speaker matched, by speakerKey().
     *
     * @return list<string>
     *   The gids written.
     */
    private function write(array $subject, int $index, WaDay $day, array $speakers): array {
        $gids = [];
        $save = function (string $html, HansardType $type, int $speaker = 0, ?string $time = null) use (&$gids, $index, $day, $subject): int {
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
                $day->url(),
                $subject['draft'] ? 1 : 0,
            ]);
        };

        $this->writeHeadings($subject, $save);
        foreach ($subject['items'] as $item) {
            if ($item['kind'] === 'procedural') {
                $save($item['html'], HansardType::Procedural);
            } else {
                $speaker = $speakers[self::speakerKey($item)] ?? 0;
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
