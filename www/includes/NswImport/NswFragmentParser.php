<?php

namespace OpenAustralia\TWFY\NswImport;

/**
 * Turns one NSW Hansard fragment (the XML the Parliament's API sends for one topic) into the items twfy stores:
 * headings, speeches and procedural text.
 *
 * A speech starts at a paragraph that names its speaker. The NSW markup puts the member's ID in an anchor just before
 * an interjection, and in the name span of a speech, so each speech gets the member ID of its speaker.
 */
class NswFragmentParser {

    private const XHTML = 'http://www.w3.org/1999/xhtml';

    /**
     * Spans that make up the heading of a speech: the speaker's name, electorate, time and punctuation.
     */
    private const HEADER_CLASSES = [
        'MemberSpeech-H', 'MemberUpper-H', 'MemberLower-H', 'MemberQuestion-H', 'MemberAnswer-H', 'OfficeSpeech-H',
        'OfficeUpper-H', 'Electorate-H', 'Time-H', 'HiddenTime-H', 'MinisterialTitles-H', 'GeneralBold-H',
    ];

    /**
     * The spans that hold a speaker's name.
     */
    private const NAME_CLASSES = [
        'MemberSpeech-H', 'MemberUpper-H', 'MemberLower-H', 'MemberQuestion-H', 'MemberAnswer-H', 'OfficeSpeech-H',
    ];

    private \DOMXPath $xpath;

    /**
     * @var list<array<string, mixed>>
     */
    private array $items;

    /**
     * @var array<int, array{names: list<string>, electorate: string}>
     */
    private array $speakers;

    /**
     * @var array<string, mixed>|null
     */
    private ?array $speech;

    /**
     * @var array<string, mixed>|null
     */
    private ?array $procedural;

    /**
     * The member ID an anchor gave for the next speech.
     */
    private ?int $pending;

    /**
     * Reads a fragment.
     *
     * @param string $xml
     *   The fragment, exactly as the API sent it.
     *
     * @return array{proceeding: string, items: list<array<string, mixed>>, speakers: array<int, array{names: list<string>, electorate: string}>}
     *   The proceeding the topic belongs to, the items in order, and every speaker seen. An item has a kind of 'minor' (a heading), 'speech' or 'procedural', and its html. A speech also has
     *   a speaker (a member ID, or NULL when the markup gave none), a speakername and a time.
     */
    public function parse(string $xml): array {
        $this->xpath = new \DOMXPath(Xml::load($xml));
        $this->items = [];
        $this->speakers = [];
        $this->speech = null;
        $this->procedural = null;
        $this->pending = null;

        $this->readTalkers();
        $body = $this->xpath->query('//fragment.text/body')->item(0);
        foreach ($body?->childNodes ?? [] as $node) {
            if ($node instanceof \DOMElement) {
                $this->readNode($node);
            }
        }
        $this->flush();

        $proceeding = $this->collapse((string) $this->xpath->evaluate('string(//fragment.data/proceeding/proceedinginfo/text)'));
        return ['proceeding' => $proceeding, 'items' => $this->items, 'speakers' => $this->speakers];
    }

    /**
     * Notes each speaker the structured part of the fragment names, in full, which the spans in the text sometimes do not.
     */
    private function readTalkers(): void {
        foreach ($this->xpath->query('//fragment.data//talker') as $talker) {
            $id = (int) trim((string) $this->xpath->evaluate('string(id)', $talker));
            if ($id > 0) {
                $name = $this->collapse((string) $this->xpath->evaluate('string(name)', $talker));
                $this->record($id, [$name], $this->collapse((string) $this->xpath->evaluate('string(electorate)', $talker)));
            }
        }
    }

    /**
     * Reads one element of the fragment's body.
     */
    private function readNode(\DOMElement $node): void {
        match ($node->localName) {
            'a' => $this->readAnchor($node),
            'div' => $this->startProcedural($this->division($node)),
            'p' => $this->readParagraph($node),
            default => null,
        };
    }

    /**
     * Notes the member ID an anchor gives, which the NSW markup puts just before an interjection.
     */
    private function readAnchor(\DOMElement $anchor): void {
        if ($anchor->getAttribute('name') === 'member') {
            $this->pending = (int) $anchor->getAttribute('data-value') ?: null;
        }
    }

    /**
     * Reads one paragraph: a heading, the start of a speech, more of a speech, or procedural text.
     */
    private function readParagraph(\DOMElement $paragraph): void {
        $class = $paragraph->getAttribute('class');
        $nameSpans = $this->spans($paragraph, self::NAME_CLASSES)
            // A presiding officer is labelled by office, such as "The SPEAKER:" or "TEMPORARY SPEAKER ( Mr Mark Hodges ):".
            ?: $this->spans($paragraph, ['OfficeUpper-H']);

        if ($class === 'SubDebate-H' || $class === 'SubSubDebate-H') {
            $this->flush();
            $this->items[] = ['kind' => 'minor', 'html' => $this->escape($this->collapse($paragraph->textContent))];
        } elseif ($nameSpans !== []) {
            $this->startSpeech($paragraph, $nameSpans);
        } elseif ($class === 'DivisionSummary-H') {
            $this->startProcedural('');
            $text = implode(' ', array_map(fn (\DOMNode $node): string => $node->textContent, iterator_to_array($this->xpath->query('.//text()', $paragraph))));
            $this->appendParagraph($this->procedural, $this->escape($this->collapse($text)));
        } elseif ($class === 'Normal-P' && $this->speech !== null) {
            $this->appendParagraph($this->speech, $this->bodyHtml($paragraph, false));
        } else {
            // Anything else is not a member speaking: a motion, a note such as "The House divided", or text with no
            // speaker.
            $this->flushItem($this->speech);
            $this->procedural ??= ['kind' => 'procedural', 'html' => ''];
            $this->appendParagraph($this->procedural, $this->bodyHtml($paragraph, false));
        }
    }

    /**
     * Starts a speech at the paragraph that names its speaker.
     *
     * @param \DOMElement $paragraph
     *   The paragraph.
     * @param list<\DOMElement> $nameSpans
     *   The spans holding the speaker's name.
     */
    private function startSpeech(\DOMElement $paragraph, array $nameSpans): void {
        $this->flush();
        $id = (int) $nameSpans[0]->getAttribute('data-value') ?: $this->pending;
        $this->pending = null;
        $names = array_values(array_filter(array_map(fn (\DOMElement $span): string => rtrim($this->collapse($span->textContent), ': '), $nameSpans)));
        if ($id !== null) {
            $this->record($id, $names, $this->spanText($paragraph, 'Electorate-H'));
        }
        $this->speech = [
            'kind' => 'speech',
            'speaker' => $id,
            'speakername' => $names[0] ?? '',
            'time' => $this->time($paragraph),
            'html' => '',
        ];
        $this->appendParagraph($this->speech, $this->bodyHtml($paragraph, true));
    }

    /**
     * Closes what is open and starts a procedural item.
     */
    private function startProcedural(string $html): void {
        $this->flush();
        $this->procedural = ['kind' => 'procedural', 'html' => $html];
    }

    /**
     * Adds the open speech and procedural item, if any, to the items, and clears them.
     */
    private function flush(): void {
        $this->flushItem($this->speech);
        $this->flushItem($this->procedural);
    }

    /**
     * Adds an open item to the items unless it is empty, and clears it.
     *
     * @param array<string, mixed>|null $open
     *   The open item.
     */
    private function flushItem(?array &$open): void {
        if ($open !== null && $open['html'] !== '') {
            $this->items[] = $open;
        }
        $open = null;
    }

    /**
     * Adds a paragraph to an item, unless it is empty.
     *
     * @param array<string, mixed> $item
     *   The item.
     * @param string $html
     *   The paragraph's text as HTML.
     */
    private function appendParagraph(array &$item, string $html): void {
        if ($html !== '') {
            $item['html'] .= '<p>' . $html . '</p>';
        }
    }

    /**
     * Notes the names and electorate printed for a speaker.
     *
     * @param int $id
     *   The member ID.
     * @param list<string> $names
     *   The names printed.
     * @param string $electorate
     *   The electorate printed, or an empty string.
     */
    private function record(int $id, array $names, string $electorate): void {
        $this->speakers[$id]['names'] ??= [];
        $this->speakers[$id]['electorate'] ??= '';
        array_push($this->speakers[$id]['names'], ...array_filter($names, fn (string $name): bool => $name !== ''));
        if ($this->speakers[$id]['electorate'] === '') {
            $this->speakers[$id]['electorate'] = $electorate;
        }
    }

    /**
     * Every span in a paragraph with one of the classes, in order.
     *
     * @param \DOMElement $paragraph
     *   The paragraph.
     * @param list<string> $classes
     *   The class names.
     *
     * @return list<\DOMElement>
     *   The spans.
     */
    private function spans(\DOMElement $paragraph, array $classes): array {
        $found = [];
        foreach ($paragraph->getElementsByTagNameNS(self::XHTML, 'span') as $span) {
            if (in_array($span->getAttribute('class'), $classes, true)) {
                $found[] = $span;
            }
        }
        return $found;
    }

    /**
     * The text of a paragraph's first span of a class, or an empty string when it has none.
     */
    private function spanText(\DOMElement $paragraph, string $class): string {
        return $this->collapse($this->spans($paragraph, [$class])[0]?->textContent ?? '');
    }

    /**
     * The time a speech began, from the speaker's heading, as HH:MM:SS.
     */
    private function time(\DOMElement $paragraph): ?string {
        $time = $this->spanText($paragraph, 'Time-H');
        if (!preg_match('/^(\d{1,2}):(\d\d)$/', $time, $match) || (int) $match[1] > 23 || (int) $match[2] > 59) {
            return null;
        }
        // The Hansard has printed seconds such as ":79", so anything that is not a second counts as none.
        $seconds = $this->spanText($paragraph, 'HiddenTime-H');
        $seconds = preg_match('/^:?(\d\d)$/', $seconds, $second) && (int) $second[1] < 60 ? $second[1] : '00';
        return sprintf('%02d:%s:%s', (int) $match[1], $match[2], $seconds);
    }

    /**
     * A paragraph's text as HTML, with italics kept, and the speaker's heading taken off when it has one.
     */
    private function bodyHtml(\DOMElement $paragraph, bool $hasHeader): string {
        $copy = $paragraph->cloneNode(true);
        if ($hasHeader && $copy instanceof \DOMElement) {
            $remove = [];
            foreach ($copy->getElementsByTagNameNS(self::XHTML, 'span') as $span) {
                if (in_array($span->getAttribute('class'), self::HEADER_CLASSES, true)) {
                    $remove[] = $span;
                }
            }
            foreach ($remove as $span) {
                $span->parentNode?->removeChild($span);
            }
        }
        $html = $this->collapse($this->inline($copy));
        return $hasHeader ? ltrim($html, ': ') : $html;
    }

    /**
     * The text inside a node as HTML. Italic spans become <i>, and everything else is text.
     */
    private function inline(\DOMNode $node): string {
        $html = '';
        foreach ($node->childNodes as $child) {
            if ($child instanceof \DOMText) {
                $html .= $this->escape($child->data);
            } elseif ($child instanceof \DOMElement) {
                $inner = $this->inline($child);
                $html .= str_contains($child->getAttribute('class'), 'Italic') && trim($inner) !== '' ? '<i>' . $inner . '</i>' : $inner;
            }
        }
        return $html;
    }

    /**
     * A division's table of names, as one paragraph for each group, such as "AYES: Anderson, K; Hannan, J".
     */
    private function division(\DOMElement $division): string {
        $groups = [];
        foreach ($division->getElementsByTagNameNS(self::XHTML, 'p') as $paragraph) {
            $text = $this->collapse($paragraph->textContent);
            if ($text === '') {
                continue;
            }
            $isHeading = $paragraph->getAttribute('class') === 'DivisionHeading-P';
            if ($isHeading || $groups === []) {
                $groups[] = ['heading' => $isHeading ? $text : '', 'names' => []];
            }
            if (!$isHeading) {
                $groups[array_key_last($groups)]['names'][] = $text;
            }
        }
        return implode('', array_map(
            fn (array $group): string => '<p>' . $this->escape(trim($group['heading'] . ': ' . implode('; ', $group['names']), ': ')) . '</p>',
            $groups,
        ));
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
    private function collapse(string $text): string {
        return trim((string) preg_replace('/\s+/u', ' ', $text));
    }

}
