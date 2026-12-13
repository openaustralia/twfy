<?php

namespace OpenAustralia\TWFY\VicImport;

use OpenAustralia\TWFY\States\StateImportException;

/**
 * Turns one saved Parliament of Victoria Hansard page (one debate, as the website shows it) into the items twfy
 * stores: headings, speeches and procedural text. It also reads the day's table of contents, which every page carries.
 *
 * The page's Hansard sits in a div with the class HpsHansard. Each speech, interjection and ruling is a div the site
 * marks as a "speech-wrapper", whose id starts with the speaker's member number, such as "110" or "110X2" for their
 * second turn. A few speeches, such as the one that moves the adjournment, are plain paragraphs that start with the
 * speaker's name in bold and have no number, so the loader finds them by name.
 */
class VicPageParser {

    /**
     * A speaker's label after the name: the electorate and any office in brackets, then the time, such as
     * " (Niddrie – Premier) (14:04):".
     */
    private const LABEL = '/^\s*\((?<seat>[^()]*(?:\([^()]*\)[^()]*)*)\)\s*\((?<time>\d{1,2}:\d{2})\)\s*:?\s*/u';

    /**
     * The proceeding the page names, or an empty string.
     */
    private string $proceeding;

    /**
     * @var list<array<string, mixed>>
     */
    private array $items;

    /**
     * @var array<int, array{names: list<string>, electorate: string}>
     */
    private array $speakers;

    /**
     * The open procedural item.
     *
     * @var array<string, mixed>|null
     */
    private ?array $procedural;

    /**
     * The open speech that had no member number.
     *
     * @var array<string, mixed>|null
     */
    private ?array $loose;

    /**
     * Reads a page.
     *
     * @param string $html
     *   The page, exactly as the website sent it.
     *
     * @return array{proceeding: string, items: list<array<string, mixed>>, speakers: array<int, array{names: list<string>, electorate: string}>}
     *   The proceeding the page belongs to, or an empty string when the page does not name one, the items in order, and
     *   every speaker with a member number. An item has a kind of 'minor' (a heading), 'speech' or 'procedural', and
     *   its html. A speech also has a speaker (a member number, or null when the page gave none), a speakername and a
     *   time.
     */
    public function parse(string $html): array {
        $xpath = new \DOMXPath(self::load($html));
        $hansard = $xpath->query('//div[contains(concat(" ", normalize-space(@class), " "), " HpsHansard ")]')->item(0);
        if (!$hansard instanceof \DOMElement) {
            throw new StateImportException('The page has no Hansard text');
        }

        $this->proceeding = '';
        $this->items = [];
        $this->speakers = [];
        $this->procedural = null;
        $this->loose = null;
        foreach ($hansard->childNodes as $node) {
            if ($node instanceof \DOMElement) {
                $this->readNode($node);
            }
        }
        $this->flush();

        return ['proceeding' => $this->proceeding, 'items' => $this->items, 'speakers' => $this->speakers];
    }

    /**
     * Reads one element of the page's Hansard text: a numbered speech, or a paragraph.
     */
    private function readNode(\DOMElement $node): void {
        if ($node->localName === 'div' && $node->getAttribute('data-js-hook') === 'speech-wrapper') {
            $this->flush();
            $speech = $this->speech($node);
            if ($speech['speaker'] !== null) {
                $this->record($this->speakers, $speech['speaker'], $speech['speakername'], $speech['electorate']);
            }
            unset($speech['electorate']);
            $this->items[] = $speech;
        } elseif ($node->localName === 'p') {
            $this->readParagraph($node);
        }
    }

    /**
     * Reads one paragraph: a heading, the start of a speech with no number, or text for the open item.
     */
    private function readParagraph(\DOMElement $node): void {
        $heading = $this->heading($node);
        if ($heading !== null) {
            $this->flush();
            if ($heading['kind'] === 'proceeding') {
                $this->proceeding = $heading['text'];
            } elseif ($heading['kind'] === 'minor') {
                $this->items[] = ['kind' => 'minor', 'html' => self::escape($heading['text'])];
            }
            return;
        }
        $start = $this->unnumberedSpeech($node);
        if ($start !== null) {
            $this->flush();
            $this->loose = $start;
            return;
        }

        // A division or a procedural line, such as "House adjourned 6:36 pm.", ends a speech that had no number.
        if ($this->loose !== null && ($this->hasClass($node, 'HpsDivision') || $this->startsWith($node, 'NormalBold'))) {
            $this->flush();
        }
        if ($this->loose !== null) {
            $this->loose['html'] .= $this->paragraph($node);
        } else {
            $this->procedural ??= ['kind' => 'procedural', 'html' => ''];
            $this->procedural['html'] .= $this->paragraph($node);
        }
    }

    /**
     * Adds the open speech with no number and the open procedural item, if any, to the items, and clears them.
     */
    private function flush(): void {
        foreach (['loose', 'procedural'] as $open) {
            if ($this->$open !== null && $this->$open['html'] !== '') {
                $this->items[] = $this->$open;
            }
            $this->$open = null;
        }
    }

    /**
     * The day's table of contents, which every page carries: each page of the day in order, with the proceeding it
     * is listed under.
     *
     * @return list<array{id: string, proceeding: string}>
     *   The pages, each once.
     */
    public function contents(string $html): array {
        $xpath = new \DOMXPath(self::load($html));
        $list = $xpath->query('//table-of-contents//ul')->item(0);
        $pages = [];
        foreach ($list?->childNodes ?? [] as $entry) {
            if (!$entry instanceof \DOMElement || $entry->localName !== 'li') {
                continue;
            }
            $proceeding = self::collapse((string) $xpath->evaluate('string(.//summary[1]//h5[1])', $entry));
            foreach ($xpath->query('.//a[@href]', $entry) as $link) {
                if (preg_match('{/hansard-details/(HANSARD-[0-9-]+)}', $link->getAttribute('href'), $match) && !isset($pages[$match[1]])) {
                    $pages[$match[1]] = ['id' => $match[1], 'proceeding' => $proceeding];
                }
            }
        }
        return array_values($pages);
    }

    /**
     * Whether the page is a proof, not yet the corrected transcript.
     */
    public function isProof(string $html): bool {
        return preg_match('/data-is-proof="true"/i', $html) === 1;
    }

    /**
     * Reads a speech-wrapper div.
     *
     * @return array{kind: string, speaker: int|null, speakername: string, electorate: string, time: string|null, html: string}
     *   The speech.
     */
    private function speech(\DOMElement $wrapper): array {
        $speaker = preg_match('/^(\d+)/', $wrapper->getAttribute('id'), $match) ? (int) $match[1] : null;
        $name = '';
        $electorate = '';
        $time = null;
        $html = '';
        foreach ($wrapper->getElementsByTagName('p') as $paragraph) {
            $by = $this->firstWithClass($paragraph, 'HpsBy');
            if ($by !== null && $name === '') {
                $link = $by->getElementsByTagName('a')->item(0);
                $label = self::collapse($by->textContent);
                $printed = $link instanceof \DOMElement && $link->getAttribute('data-speaker-name') !== '' ? self::collapse($link->getAttribute('data-speaker-name')) : $this->nameOf($label);
                [$electorate, $time] = $this->seatAndTime(mb_substr($label, mb_strlen($this->nameOf($label))));
                $name = $printed;
                $by->parentNode->removeChild($by);
                // An interjection is printed as its label alone, "Ada Example interjected.", and says no more.
                if (preg_match('/^(.*\S)\s+interjected\.?$/u', $label, $interjection)) {
                    $name = $interjection[1];
                    $html .= '<p><i>interjected.</i></p>';
                }
            }
            $html .= $this->paragraph($paragraph);
        }
        return ['kind' => 'speech', 'speaker' => $speaker, 'speakername' => $name, 'electorate' => $electorate, 'time' => $time, 'html' => $html];
    }

    /**
     * A paragraph that starts a speech with the speaker's name in bold and no member number, or null for any other.
     *
     * @return array{kind: string, speaker: null, speakername: string, time: string|null, html: string}|null
     *   The start of the speech.
     */
    private function unnumberedSpeech(\DOMElement $paragraph): ?array {
        $first = $this->firstElement($paragraph);
        if ($first === null || !$this->hasClass($first, 'HpsBold')) {
            return null;
        }
        $after = '';
        for ($node = $first->nextSibling; $node !== null; $node = $node->nextSibling) {
            $after .= $node->textContent;
        }
        if (!preg_match(self::LABEL, $after)) {
            return null;
        }
        $name = self::collapse($first->textContent);
        [, $time] = $this->seatAndTime($after);
        $paragraph->removeChild($first);
        // Drops the label, which is all text up to the colon after the time.
        $label = preg_match(self::LABEL, $after, $match) ? $match[0] : '';
        $html = $this->paragraph($paragraph, mb_strlen($label));
        return ['kind' => 'speech', 'speaker' => null, 'speakername' => $name, 'time' => $time, 'html' => $html];
    }

    /**
     * What heading a paragraph is, if it is one: the proceeding, a heading within it, or the date line, which is left
     * out.
     *
     * @return array{kind: string, text: string}|null
     *   The kind ('proceeding', 'minor' or 'skip') and the text, or null when it is not a heading.
     */
    private function heading(\DOMElement $paragraph): ?array {
        $first = $this->firstElement($paragraph);
        if ($first === null) {
            return null;
        }
        $kind = match (true) {
            $this->hasClass($first, 'HpsProceedingHeading') => 'proceeding',
            $this->hasClass($first, 'HpsSubjectHeading'), $this->hasClass($first, 'HpsSubproceedingHeading') => 'minor',
            $this->hasClass($first, 'SODBCH12') => 'skip',
            default => null,
        };
        return $kind === null ? null : ['kind' => $kind, 'text' => self::collapse($paragraph->textContent)];
    }

    /**
     * A paragraph as stored HTML: a <p>, indented when the Hansard indents it, with italic terms kept.
     *
     * @param \DOMElement $paragraph
     *   The paragraph.
     * @param int $skip
     *   How many characters of text to leave out at the start, for a label already read.
     *
     * @return string
     *   The HTML, or an empty string for a paragraph with no text.
     */
    private function paragraph(\DOMElement $paragraph, int $skip = 0): string {
        $inner = trim((string) preg_replace('/\s+/u', ' ', $this->inner($paragraph, $skip)));
        if ($inner === '' || trim(strip_tags($inner)) === '') {
            return '';
        }
        $indented = $this->firstElement($paragraph) !== null && preg_match('/\b(Indent|List)\d*\b/', $this->firstElement($paragraph)->getAttribute('class'));
        return ($indented ? '<p class="indent">' : '<p>') . $inner . '</p>';
    }

    /**
     * The text inside a node as HTML: bold and italic spans are kept, the page's photos and menus are left out, and
     * everything else is text.
     */
    private function inner(\DOMNode $node, int &$skip = 0): string {
        $html = '';
        foreach ($node->childNodes as $child) {
            if ($child instanceof \DOMText) {
                $text = $child->textContent;
                if ($skip > 0) {
                    $cut = min($skip, mb_strlen($text));
                    $text = mb_substr($text, $cut);
                    $skip -= $cut;
                }
                $html .= self::escape($text);
                continue;
            }
            if (!$child instanceof \DOMElement || in_array($child->localName, ['img', 'script', 'style'], true)) {
                continue;
            }
            if ($child->getAttribute('data-js-hook') === 'speaker-info' || $child->hasAttribute('data-hansard-shareable')) {
                continue;
            }
            $inner = $this->inner($child, $skip);
            $html .= match (true) {
                trim($inner) === '' => $inner,
                $this->hasClass($child, 'HpsBold') || $this->hasClass($child, 'NormalBold') => $this->wrap('b', $inner),
                $this->hasClass($child, 'HpsTerm') || $this->hasClass($child, 'HpsItalic') || in_array($child->localName, ['i', 'em'], true) => $this->wrap('i', $inner),
                default => $inner,
            };
        }
        return $html;
    }

    /**
     * Some HTML in a tag, with any space at its ends left outside, so "Ayes (2): " reads "<i>Ayes (2):</i> ".
     */
    private function wrap(string $tag, string $html): string {
        preg_match('/^(\s*)(.*?)(\s*)$/su', $html, $parts);
        return $parts[1] . "<$tag>" . $parts[2] . "</$tag>" . $parts[3];
    }

    /**
     * The speaker's name at the start of a label such as "Ben CARROLL (Niddrie – Premier) (14:04):".
     */
    private function nameOf(string $label): string {
        return trim((string) preg_replace('/\s*(\(.*)?:?\s*$/u', '', $label), " :");
    }

    /**
     * The electorate and time in what follows a speaker's name, such as " (Niddrie – Premier) (14:04):".
     *
     * @return array{string, string|null}
     *   The electorate, without the office after it, and the time as HH:MM:SS, or null when there is none.
     */
    private function seatAndTime(string $label): array {
        if (!preg_match(self::LABEL, $label, $match)) {
            return ['', null];
        }
        $seat = self::collapse((string) preg_replace('/\s+[–—-]\s+.*$/u', '', $match['seat']));
        [$hours, $minutes] = explode(':', $match['time']);
        return [$seat, sprintf('%02d:%02d:00', $hours, $minutes)];
    }

    /**
     * Notes a speaker seen on the page.
     *
     * @param array<int, array{names: list<string>, electorate: string}> $speakers
     *   The speakers so far.
     * @param int $id
     *   The speaker's member number.
     * @param string $name
     *   The name printed, or an empty string.
     * @param string $electorate
     *   The electorate printed, or an empty string.
     */
    private function record(array &$speakers, int $id, string $name, string $electorate): void {
        if ($name !== '') {
            $speakers[$id]['names'][] = $name;
        }
        $speakers[$id]['names'] ??= [];
        $speakers[$id]['electorate'] = ($speakers[$id]['electorate'] ?? '') ?: $electorate;
    }

    /**
     * The first child element of a node.
     */
    private function firstElement(\DOMElement $node): ?\DOMElement {
        foreach ($node->childNodes as $child) {
            if ($child instanceof \DOMElement) {
                return $child;
            }
            if ($child instanceof \DOMText && trim($child->textContent) !== '') {
                return null;
            }
        }
        return null;
    }

    /**
     * Whether a paragraph starts with an element with a class.
     */
    private function startsWith(\DOMElement $paragraph, string $class): bool {
        $first = $this->firstElement($paragraph);
        return $first !== null && $this->hasClass($first, $class);
    }

    /**
     * The first element inside a node with a class.
     */
    private function firstWithClass(\DOMElement $node, string $class): ?\DOMElement {
        foreach ($node->getElementsByTagName('*') as $element) {
            if ($this->hasClass($element, $class)) {
                return $element;
            }
        }
        return null;
    }

    /**
     * Whether an element has a class.
     */
    private function hasClass(\DOMElement $element, string $class): bool {
        return in_array($class, preg_split('/\s+/', $element->getAttribute('class')), true);
    }

    /**
     * Reads a page quietly. The site sends HTML5 with its own elements, which the parser does not know but keeps.
     */
    private static function load(string $html): \DOMDocument {
        $document = new \DOMDocument();
        $previous = libxml_use_internal_errors(true);
        try {
            $loaded = $document->loadHTML('<?xml encoding="UTF-8">' . $html, LIBXML_NONET | LIBXML_COMPACT);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
        if (!$loaded) {
            throw new StateImportException('Could not read a Victorian Hansard page');
        }
        return $document;
    }

    /**
     * Text made safe to put in HTML.
     */
    public static function escape(string $text): string {
        return htmlspecialchars($text, ENT_NOQUOTES | ENT_SUBSTITUTE);
    }

    /**
     * Squeezes runs of white space, including non-breaking spaces, to one space, and trims the ends.
     */
    public static function collapse(string $text): string {
        return trim((string) preg_replace('/\s+/u', ' ', $text));
    }

}
