<?php

namespace OpenAustralia\TWFY\SaImport;

/**
 * Reads one subject of the Parliament of South Australia's Hansard, as the Hansard API's XML gives it, into the items
 * twfy stores.
 *
 * A subject sits in a proceeding, such as "Question Time", and holds talkers, each one person's speech, question or
 * interjection, and text that belongs to no one, such as "Adjourned debate on second reading." A bill's stages are
 * subproceedings, such as "Second Reading", which hold the same.
 */
final class SaSubjectParser {

    /**
     * Elements that hold nothing to show: the speaker's name and time, which twfy shows its own way, and page marks.
     */
    private const SKIPPED = ['by', 'timeStamp', 'bookmark', 'page', 'heading'];

    /**
     * Creates the parser.
     *
     * @param string $idAttribute
     *   The talker attribute that holds a member's number: id in South Australia's Hansard, referenceid in Western
     *   Australia's, whose id is the Hansard system's own.
     */
    public function __construct(private readonly string $idAttribute = 'id') {
    }

    /**
     * Reads a subject.
     *
     * @return array{proceeding: string, subject: string, draft: bool, items: list<array<string, mixed>>, speakers: array<int, array{names: list<string>, electorate: string}>}
     *   The proceeding's and subject's names, whether the Hansard is not published in its final form yet, the items in
     *   order, and each member who spoke by their number, with the names printed and their electorate. An item has a
     *   kind (speech or procedural) and its html; a speech also has its speaker's number, or null for an office such as
     *   "The Speaker", the name printed, its time, and whether the speaker spoke as a member rather than an office.
     *
     * @throws \InvalidArgumentException
     *   When the XML is not a Hansard subject.
     */
    public function parse(string $xml): array {
        $document = new \DOMDocument();
        if ($xml === '' || !$document->loadXML($xml, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING)) {
            throw new \InvalidArgumentException('The subject is not XML');
        }
        $xpath = new \DOMXPath($document);
        $subject = $xpath->query('/hansard/proceeding/subject')->item(0);
        if (!$subject instanceof \DOMElement) {
            throw new \InvalidArgumentException('The XML has no subject');
        }
        return $this->parseSubject(
          $subject,
          self::squeeze($xpath->evaluate('string(/hansard/proceeding/name)')),
          self::squeeze($xpath->evaluate('string(/hansard/reviewStage)')) !== 'published',
        );
    }

    /**
     * Reads a subject element, for Hansard that holds a whole day's subjects in one document.
     *
     * @param \DOMElement $subject
     *   The subject.
     * @param string $proceeding
     *   The name of the proceeding it is in.
     * @param bool $draft
     *   Whether the Hansard is not published in its final form yet.
     *
     * @return array{proceeding: string, subject: string, draft: bool, items: list<array<string, mixed>>, speakers: array<int, array{names: list<string>, electorate: string}>}
     *   What parse() returns.
     */
    public function parseSubject(\DOMElement $subject, string $proceeding, bool $draft): array {
        $result = [
            'proceeding' => $proceeding,
            'subject' => self::squeeze($this->childText($subject, 'name')),
            'draft' => $draft,
            'items' => [],
            'speakers' => [],
        ];
        $this->readBody($subject, $result);
        return $result;
    }

    /**
     * Escapes text for the html twfy stores.
     */
    public static function escape(string $text): string {
        return htmlspecialchars($text, ENT_NOQUOTES | ENT_SUBSTITUTE);
    }

    /**
     * Reads the talkers, text, subproceedings and divisions of a subject or subproceeding, in order.
     *
     * @param \DOMElement $parent
     *   The subject, subproceeding or division.
     * @param array<string, mixed> $result
     *   What has been read so far.
     */
    private function readBody(\DOMElement $parent, array &$result): void {
        foreach ($parent->childNodes as $node) {
            if (!$node instanceof \DOMElement) {
                continue;
            }
            match ($node->tagName) {
                'talker' => $this->readTalker($node, $result),
                'text' => $this->addProcedural($this->block($node), $result),
                'subproceeding' => $this->readSubproceeding($node, $result),
                'division' => $this->readBody($node, $result),
                default => null,
            };
        }
    }

    /**
     * A subproceeding's name, in bold, then what it holds.
     *
     * @param \DOMElement $subproceeding
     *   The subproceeding.
     * @param array<string, mixed> $result
     *   What has been read so far.
     */
    private function readSubproceeding(\DOMElement $subproceeding, array &$result): void {
        $name = self::squeeze($this->childText($subproceeding, 'name'));
        if ($name !== '') {
            $this->addProcedural('<p><b>' . self::escape($name) . '</b></p>', $result);
        }
        $this->readBody($subproceeding, $result);
    }

    /**
     * A talker's speech.
     *
     * @param \DOMElement $talker
     *   The talker.
     * @param array<string, mixed> $result
     *   What has been read so far.
     */
    private function readTalker(\DOMElement $talker, array &$result): void {
        $html = '';
        foreach ($talker->childNodes as $node) {
            if ($node instanceof \DOMElement && $node->tagName === 'text') {
                $html .= $this->block($node);
            }
        }
        if ($html === '') {
            return;
        }
        $name = self::squeeze($this->childText($talker, 'name'));
        $number = $talker->getAttribute($this->idAttribute);
        $id = $talker->getAttribute('role') === 'member' && ctype_digit($number) ? (int) $number : null;
        if ($id !== null) {
            $electorate = self::squeeze($this->childText($talker, 'electorate'));
            $result['speakers'][$id]['names'][] = $name;
            $result['speakers'][$id]['electorate'] = ($result['speakers'][$id]['electorate'] ?? '') ?: $electorate;
        }
        $result['items'][] = ['kind' => 'speech', 'html' => $html, 'speaker' => $id, 'speakername' => $name, 'time' => $this->time($talker), 'member' => $talker->getAttribute('role') === 'member'];
    }

    /**
     * Adds text that belongs to no one.
     *
     * @param string $html
     *   The text, or an empty string to add nothing.
     * @param array<string, mixed> $result
     *   What has been read so far.
     */
    private function addProcedural(string $html, array &$result): void {
        if ($html !== '') {
            $result['items'][] = ['kind' => 'procedural', 'html' => $html, 'speaker' => null, 'speakername' => '', 'time' => null];
        }
    }

    /**
     * The time a talker started, as HH:MM:SS in the Parliament's own time, or null when the XML gives none.
     */
    private function time(\DOMElement $talker): ?string {
        foreach ($talker->childNodes as $node) {
            if ($node instanceof \DOMElement && $node->tagName === 'startTime') {
                return preg_match('/T(\d{2}:\d{2}:\d{2})/', $node->getAttribute('time'), $m) ? $m[1] : null;
            }
        }
        return null;
    }

    /**
     * One text element as html: a table, a list of items, a quotation or a paragraph. Empty when it only holds a
     * heading or marks.
     */
    private function block(\DOMElement $text): string {
        $html = '';
        $inline = '';
        foreach ($text->childNodes as $node) {
            $block = match (true) {
                $node instanceof \DOMElement && $node->tagName === 'table' => $this->table($node),
                $node instanceof \DOMElement && $node->tagName === 'item' => $this->paragraph(($node->getAttribute('bullet') === 'true' ? '• ' : '') . $this->inline($node), 'item'),
                $node instanceof \DOMElement && $node->tagName === 'inserted' => '<blockquote>' . $this->paragraph($this->inline($node)) . '</blockquote>',
                default => null,
            };
            if ($block === null) {
                $inline .= $this->inline($node);
                continue;
            }
            $html .= $this->paragraph($inline) . $block;
            $inline = '';
        }
        return $html . $this->paragraph($inline);
    }

    /**
     * A paragraph, or nothing when it would be empty.
     */
    private function paragraph(string $inline, string $class = ''): string {
        $inline = trim((string) preg_replace('/\s+/u', ' ', $inline));
        if ($inline === '' || $inline === '<blockquote></blockquote>') {
            return '';
        }
        return ($class === '' ? '<p>' : "<p class=\"$class\">") . $inline . '</p>';
    }

    /**
     * A node's text as inline html, keeping superscripts, italics for terms and interjections, and bold for
     * subheadings.
     */
    private function inline(\DOMNode $node): string {
        if ($node instanceof \DOMText) {
            // Some text holds a tab written as an escaped entity, such as "Ayes&#x9;5".
            return self::escape(str_replace('&#x9;', ' ', $node->textContent));
        }
        if (!$node instanceof \DOMElement || in_array($node->tagName, self::SKIPPED, true)) {
            return '';
        }
        $inner = '';
        foreach ($node->childNodes as $child) {
            $inner .= $this->inline($child);
        }
        return match ($node->tagName) {
            'sup' => "<sup>$inner</sup>",
            'term', 'event' => "<i>$inner</i>",
            'subheading' => "<b>$inner</b>",
            default => $inner,
        };
    }

    /**
     * A table, with its rows and cells.
     */
    private function table(\DOMElement $table): string {
        $rows = '';
        foreach ($table->getElementsByTagName('row') as $row) {
            $cells = '';
            foreach ($row->childNodes as $cell) {
                if ($cell instanceof \DOMElement) {
                    $cells .= '<td>' . trim((string) preg_replace('/\s+/u', ' ', $this->inline($cell))) . '</td>';
                }
            }
            $rows .= "<tr>$cells</tr>";
        }
        return $rows === '' ? '' : "<table>$rows</table>";
    }

    /**
     * The text of an element's first child with a tag name, or an empty string.
     */
    private function childText(\DOMElement $parent, string $tag): string {
        foreach ($parent->childNodes as $node) {
            if ($node instanceof \DOMElement && $node->tagName === $tag) {
                return $node->textContent;
            }
        }
        return '';
    }

    /**
     * Squeezes runs of white space, including non-breaking spaces, to one space, and trims the ends.
     */
    public static function squeeze(string $text): string {
        return trim((string) preg_replace('/\s+/u', ' ', $text));
    }

}
