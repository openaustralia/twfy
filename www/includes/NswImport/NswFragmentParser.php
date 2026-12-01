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

    /**
     * Reads a fragment.
     *
     * @param string $xml
     *   The fragment, exactly as the API sent it.
     *
     * @return array{proceeding: string, draft: bool, items: list<array<string, mixed>>, speakers: array<int, array{names: list<string>, electorate: string}>}
     *   The proceeding the topic belongs to, whether the text is a draft, the items in order, and every speaker
     *   seen. An item has a kind of 'minor' (a heading), 'speech' or 'procedural', and its html. A speech also has
     *   a speaker (a member ID, or NULL when the markup gave none), a speakername and a time.
     */
    public function parse(string $xml): array {
        $document = new \DOMDocument();
        if (!@$document->loadXML($xml, LIBXML_NONET)) {
            throw new \RuntimeException('Could not parse a NSW fragment');
        }
        $xpath = new \DOMXPath($document);
        $proceeding = $this->collapse((string) $xpath->evaluate('string(//fragment.data/proceeding/proceedinginfo/text)'));
        $draft = trim((string) $xpath->evaluate('string(//hansard.header/draft)')) === 'true';

        $items = [];
        $speakers = [];
        // The structured part of the fragment names each speaker in full, which the spans in the text sometimes do not.
        foreach ($xpath->query('//fragment.data//talker') as $talker) {
            $id = (int) trim((string) $xpath->evaluate('string(id)', $talker));
            if ($id > 0) {
                $this->record($speakers, $id, [$this->collapse((string) $xpath->evaluate('string(name)', $talker))], $this->collapse((string) $xpath->evaluate('string(electorate)', $talker)));
            }
        }
        $speech = null;
        $procedural = null;
        $pending = null;

        $body = $xpath->query('//fragment.text/body')->item(0);
        foreach ($body?->childNodes ?? [] as $node) {
            if (!$node instanceof \DOMElement) {
                continue;
            }
            if ($node->localName === 'a') {
                if ($node->getAttribute('name') === 'member') {
                    $pending = (int) $node->getAttribute('data-value') ?: null;
                }
                continue;
            }
            if ($node->localName === 'div') {
                $this->flush($items, $speech, $procedural);
                $procedural = ['kind' => 'procedural', 'html' => $this->division($node)];
                continue;
            }
            if ($node->localName !== 'p') {
                continue;
            }

            $class = $node->getAttribute('class');
            if ($class === 'SubDebate-H' || $class === 'SubSubDebate-H') {
                $this->flush($items, $speech, $procedural);
                $items[] = ['kind' => 'minor', 'html' => htmlspecialchars($this->collapse($node->textContent), ENT_NOQUOTES | ENT_SUBSTITUTE)];
                continue;
            }

            $nameSpans = $this->spans($node, self::NAME_CLASSES);
            if ($nameSpans === []) {
                // A presiding officer is labelled by office, such as "The SPEAKER:" or "TEMPORARY SPEAKER ( Mr Mark Hodges ):".
                $nameSpans = $this->spans($node, ['OfficeUpper-H']);
            }
            if ($nameSpans !== []) {
                $this->flush($items, $speech, $procedural);
                $id = (int) $nameSpans[0]->getAttribute('data-value') ?: $pending;
                $pending = null;
                $names = array_values(array_filter(array_map(fn (\DOMElement $span): string => rtrim($this->collapse($span->textContent), ': '), $nameSpans)));
                $name = $names[0] ?? '';
                if ($id !== null) {
                    $this->record($speakers, $id, $names, $this->collapse($this->firstSpan($node, ['Electorate-H'])?->textContent ?? ''));
                }
                $speech = [
                    'kind' => 'speech',
                    'speaker' => $id,
                    'speakername' => $name,
                    'time' => $this->time($node),
                    'html' => '',
                ];
                $this->appendParagraph($speech, $this->bodyHtml($node, true));
                continue;
            }

            if ($class === 'DivisionSummary-H') {
                $this->flush($items, $speech, $procedural);
                $procedural = ['kind' => 'procedural', 'html' => ''];
                $text = $this->collapse(implode(' ', array_map(fn (\DOMNode $n): string => $n->textContent, iterator_to_array($xpath->query('.//text()', $node)))));
                $this->appendParagraph($procedural, htmlspecialchars($text, ENT_NOQUOTES | ENT_SUBSTITUTE));
                continue;
            }

            if ($class === 'Normal-P' && $speech !== null) {
                $this->appendParagraph($speech, $this->bodyHtml($node, false));
                continue;
            }

            // Anything else is not a member speaking: a motion, a note such as "The House divided", or text with no
            // speaker.
            if ($speech !== null) {
                $items[] = $speech;
                $speech = null;
            }
            $procedural ??= ['kind' => 'procedural', 'html' => ''];
            $this->appendParagraph($procedural, $this->bodyHtml($node, false));
        }
        $this->flush($items, $speech, $procedural);

        return ['proceeding' => $proceeding, 'draft' => $draft, 'items' => $items, 'speakers' => $speakers];
    }

    /**
     * Adds the open speech and procedural item, if any, to the items, and clears them.
     *
     * @param list<array<string, mixed>> $items
     *   The items so far.
     * @param array<string, mixed>|null $speech
     *   The open speech.
     * @param array<string, mixed>|null $procedural
     *   The open procedural item.
     */
    private function flush(array &$items, ?array &$speech, ?array &$procedural): void {
        foreach ([&$speech, &$procedural] as &$open) {
            if ($open !== null && $open['html'] !== '') {
                $items[] = $open;
            }
            $open = null;
        }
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
     * @param array<int, array{names: list<string>, electorate: string}> $speakers
     *   Every speaker seen so far.
     * @param int $id
     *   The member ID.
     * @param list<string> $names
     *   The names printed.
     * @param string $electorate
     *   The electorate printed, or an empty string.
     */
    private function record(array &$speakers, int $id, array $names, string $electorate): void {
        $speakers[$id]['names'] ??= [];
        $speakers[$id]['electorate'] ??= '';
        foreach ($names as $name) {
            if ($name !== '') {
                $speakers[$id]['names'][] = $name;
            }
        }
        if ($electorate !== '' && $speakers[$id]['electorate'] === '') {
            $speakers[$id]['electorate'] = $electorate;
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
     * The first span in a paragraph with one of the classes.
     *
     * @param \DOMElement $paragraph
     *   The paragraph.
     * @param list<string> $classes
     *   The class names.
     */
    private function firstSpan(\DOMElement $paragraph, array $classes): ?\DOMElement {
        foreach ($paragraph->getElementsByTagNameNS(self::XHTML, 'span') as $span) {
            if (in_array($span->getAttribute('class'), $classes, true)) {
                return $span;
            }
        }
        return null;
    }

    /**
     * The time a speech began, from the speaker's heading, as HH:MM:SS.
     */
    private function time(\DOMElement $paragraph): ?string {
        $time = $this->collapse($this->firstSpan($paragraph, ['Time-H'])?->textContent ?? '');
        if (!preg_match('/^(\d{1,2}):(\d\d)$/', $time, $match) || (int) $match[1] > 23 || (int) $match[2] > 59) {
            return null;
        }
        // The Hansard has printed seconds such as ":79", so anything that is not a second counts as none.
        $seconds = $this->collapse($this->firstSpan($paragraph, ['HiddenTime-H'])?->textContent ?? '');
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
                $html .= htmlspecialchars($child->wholeText === $child->data ? $child->data : $child->data, ENT_NOQUOTES | ENT_SUBSTITUTE);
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
        $html = '';
        $heading = '';
        $names = [];
        $close = function () use (&$html, &$heading, &$names): void {
            if ($heading !== '' || $names !== []) {
                $html .= '<p>' . htmlspecialchars(trim($heading . ': ' . implode('; ', $names), ': '), ENT_NOQUOTES | ENT_SUBSTITUTE) . '</p>';
            }
            $heading = '';
            $names = [];
        };
        foreach ($division->getElementsByTagNameNS(self::XHTML, 'p') as $paragraph) {
            $text = $this->collapse($paragraph->textContent);
            if ($text === '') {
                continue;
            }
            if ($paragraph->getAttribute('class') === 'DivisionHeading-P') {
                $close();
                $heading = $text;
            } else {
                $names[] = $text;
            }
        }
        $close();
        return $html;
    }

    /**
     * Squeezes runs of white space, including non-breaking spaces, to one space, and trims the ends.
     */
    private function collapse(string $text): string {
        return trim((string) preg_replace('/[\s\x{00A0}]+/u', ' ', $text));
    }

}
