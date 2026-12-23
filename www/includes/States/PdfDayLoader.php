<?php

namespace OpenAustralia\TWFY\States;

use OpenAustralia\TWFY\Enums\HansardType;
use OpenAustralia\TWFY\Models\Epobject;
use OpenAustralia\TWFY\Models\Hansard;
use OpenAustralia\TWFY\Parliament\StateChamber;
use OpenAustralia\TWFY\XmlImport\HansardRowWriter;

/**
 * Loads one sitting day the parser read from a Hansard PDF, from the folder it saved, into the hansard and epobject
 * tables. The parser's day.xml, such as the ACT's from fetch-act.rb, gives each matched speaker their member id in an
 * attribute named after the state, such as "actid".
 *
 * Gids are the chamber's prefix, the date, the major heading's number in the day and the item's place under it, so
 * loading a day again updates the rows it made before.
 */
class PdfDayLoader {

    /**
     * Where the next item goes: the ids of the heading it is under, its place in the day, and the gid's parts.
     */
    private int $section = 0;

    private int $subsection = 0;

    private int $hpos = 0;

    private int $major = 0;

    private int $place = 0;

    /**
     * The gids written so far.
     *
     * @var list<string>
     */
    private array $gids = [];

    /**
     * The attribute that holds a speaker's id, such as "actid".
     */
    private readonly string $idAttribute;

    /**
     * Finds the member rows for speakers.
     */
    private readonly StateMembers $members;

    /**
     * Creates the loader.
     *
     * @param \OpenAustralia\TWFY\XmlImport\HansardRowWriter $writer
     *   Saves each item.
     * @param \OpenAustralia\TWFY\Parliament\StateChamber $chamber
     *   The chamber whose days these are.
     */
    public function __construct(private readonly HansardRowWriter $writer, private readonly StateChamber $chamber) {
        $this->idAttribute = $chamber->state()->value . 'id';
        $this->members = new StateMembers($chamber->state());
    }

    /**
     * Loads a day.
     *
     * @param string $directory
     *   The day's folder, holding event.json and day.xml.
     *
     * @return array{items: int, members: int, removed: int, unlisted: array<int, string>}
     *   How many items were written, how many members spoke, how many items an earlier load stored for the day that
     *   this one no longer has, and the speakers the members files did not cover for the day, by the state's id, with the name
     *   the Hansard printed. The old items are deleted, so a day is replaced as a whole. Call this inside a
     *   transaction, so nobody sees the day half replaced and a failure changes nothing.
     */
    public function load(string $directory): array {
        $day = PdfDay::fromDirectory($directory, $this->chamber);
        $document = new \DOMDocument();
        if (!@$document->load($directory . '/day.xml')) {
            throw new \RuntimeException('day.xml is not XML');
        }

        $root = $document->documentElement;
        if ($root->tagName !== 'day' || $root->getAttribute('date') !== $day->date) {
            throw new \RuntimeException('day.xml does not match the sitting date in event.json');
        }
        if ($root->getAttribute('draft') !== ($day->draft ? 'true' : 'false')) {
            throw new \RuntimeException('day.xml does not match the proof status in event.json');
        }
        if ($day->draft && Hansard::onDay($this->chamber->major(), $day->date)->where('proof', false)->exists()) {
            throw new \RuntimeException('Refusing to replace published Hansard with a proof');
        }

        $this->section = $this->subsection = $this->hpos = $this->major = $this->place = 0;
        $this->gids = [];
        $memberIds = $unlisted = [];
        foreach ($root->childNodes as $node) {
            if ($node instanceof \DOMElement) {
                $this->item($node, $day, $memberIds, $unlisted);
            }
        }

        $xpath = new \DOMXPath($document);
        if (!$xpath->evaluate('boolean(/day/speech/p[normalize-space()] | /day/procedural/p[normalize-space()] | /day/division[normalize-space()])')) {
            throw new \RuntimeException('Empty sitting day');
        }
        $removed = $this->removeStale($day);
        return ['items' => count($this->gids), 'members' => count(array_filter($memberIds)), 'removed' => $removed, 'unlisted' => $unlisted];
    }

    /**
     * Saves one item of the day.
     *
     * @param \DOMElement $node
     *   The item.
     * @param \OpenAustralia\TWFY\States\PdfDay $day
     *   The day's details.
     * @param array<int, int> $memberIds
     *   Each state id's member_id, filled in as speakers appear.
     * @param array<int, string> $unlisted
     *   The speakers the members files did not cover, filled in as they appear.
     */
    private function item(\DOMElement $node, PdfDay $day, array &$memberIds, array &$unlisted): void {
        switch ($node->tagName) {
            case 'major':
                $this->major++;
                $this->place = 0;
                $this->section = $this->subsection = $this->save(self::escape($node->textContent), HansardType::MajorHeading, $day);
              break;

            case 'minor':
                $this->opening($day);
                $this->subsection = $this->save(self::escape($node->textContent), HansardType::MinorHeading, $day);
              break;

            case 'procedural':
                $this->opening($day);
                $this->save($this->paragraphs($node), HansardType::Procedural, $day);
              break;

            case 'division':
                $this->opening($day);
                $this->save($this->division($node), HansardType::Procedural, $day);
              break;

            case 'speech':
                $this->opening($day);
                $speaker = $this->speaker($node, $day, $memberIds, $unlisted);
                $html = $this->paragraphs($node);
                if ($speaker === 0) {
                    $html = '<p class="unknownspeaker">' . self::escape($this->unknownName($node)) . ':</p> ' . $html;
                }
                $this->save($html, HansardType::Speech, $day, $speaker);
              break;

            default:
              throw new \RuntimeException("Unknown sitting day item: {$node->tagName}");
        }
    }

    /**
     * Gives what comes before the first heading, such as the Speaker taking the Chair, a heading of its own.
     */
    private function opening(PdfDay $day): void {
        if ($this->major === 0) {
            $this->major = 1;
            $this->section = $this->subsection = $this->save('Commencement', HansardType::MajorHeading, $day);
        }
    }

    /**
     * The member_id of a speech's speaker, or 0 when the parser matched no member.
     *
     * @param \DOMElement $node
     *   The speech.
     * @param \OpenAustralia\TWFY\States\PdfDay $day
     *   The day's details.
     * @param array<int, int> $memberIds
     *   Each state id's member_id so far.
     * @param array<int, string> $unlisted
     *   The speakers the members files did not cover so far.
     */
    private function speaker(\DOMElement $node, PdfDay $day, array &$memberIds, array &$unlisted): int {
        $id = (int) $node->getAttribute($this->idAttribute);
        if ($id === 0) {
            return 0;
        }
        if (!isset($memberIds[$id])) {
            $name = $node->getAttribute('name');
            if (!$this->members->covers($id, $day->date)) {
                $unlisted[$id] = $name;
            }
            $memberIds[$id] = $this->members->ensure($id, self::name($name), '', $this->chamber, $day->date);
        }
        return $memberIds[$id];
    }

    /**
     * The label to print for a speaker with no member: their name, or what a nameless answer answers for, or the label
     * Hansard printed.
     */
    private function unknownName(\DOMElement $node): string {
        if ($node->getAttribute('name') !== '') {
            return $node->getAttribute('name');
        }
        if ($node->getAttribute('kind') === 'answer') {
            $portfolio = $node->getAttribute('portfolio');
            return $portfolio === '' ? 'Answer' : "Answer ($portfolio)";
        }
        return rtrim($node->getAttribute('label'), ': ');
    }

    /**
     * A name as Hansard prints it, such as "Ms SAMPLE", as the title, first name and last name of a member row.
     *
     * @return array{title: string, first: string, last: string}
     *   The parts, with the last name in title case.
     */
    private static function name(string $printed): array {
        $words = preg_split('/\s+/', trim($printed)) ?: [];
        $last = (string) array_pop($words);
        return ['title' => implode(' ', $words), 'first' => '', 'last' => mb_convert_case($last, MB_CASE_TITLE)];
    }

    /**
     * An item's paragraphs as HTML.
     */
    private function paragraphs(\DOMElement $node): string {
        $html = [];
        foreach ($node->getElementsByTagName('p') as $paragraph) {
            $html[] = '<p>' . self::escape($paragraph->textContent) . '</p>';
        }
        return implode('', $html);
    }

    /**
     * A division's ayes and noes as HTML, a paragraph each, such as "Ayes 2: Mr EXAMPLE, Ms SAMPLE".
     */
    private function division(\DOMElement $node): string {
        $html = '';
        foreach (['ayes' => 'Ayes', 'noes' => 'Noes'] as $tag => $title) {
            $names = [];
            foreach ($node->getElementsByTagName($tag)->item(0)?->getElementsByTagName('member') ?? [] as $member) {
                $names[] = self::escape($member->textContent);
            }
            $html .= '<p>' . $title . ' ' . count($names) . ($names === [] ? '' : ': ' . implode(', ', $names)) . '</p>';
        }
        return $html;
    }

    /**
     * Saves one item, and returns its epobject id.
     */
    private function save(string $html, HansardType $type, PdfDay $day, int $speaker = 0): int {
        $this->gids[] = $gid = $this->chamber->gidPrefix() . $day->date . '.' . $this->major . '.' . ++$this->place;
        $isHeading = in_array($type, [HansardType::MajorHeading, HansardType::MinorHeading], true);
        return $this->writer->save($html, [
            $gid,
            $type->value,
            $speaker,
            $this->chamber->major(),
            0,
            $type === HansardType::MajorHeading ? 0 : $this->section,
            $isHeading ? 0 : $this->subsection,
            ++$this->hpos,
            $day->date,
            null,
            $day->pdf,
            $day->draft ? 1 : 0,
        ]);
    }

    /**
     * Deletes the day's stored items that this load did not write, and returns how many.
     */
    private function removeStale(PdfDay $day): int {
        $stale = Hansard::onDay($this->chamber->major(), $day->date)
          ->whereNotIn('gid', $this->gids)
          ->pluck('epobject_id');
        foreach ($stale->chunk(500) as $ids) {
            Hansard::whereIn('epobject_id', $ids)->delete();
            Epobject::whereIn('epobject_id', $ids)->delete();
        }
        return $stale->count();
    }

    /**
     * Escapes text for the HTML the site stores.
     */
    private static function escape(string $text): string {
        return htmlspecialchars($text, ENT_NOQUOTES | ENT_SUBSTITUTE);
    }

}
