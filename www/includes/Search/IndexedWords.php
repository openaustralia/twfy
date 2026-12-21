<?php

namespace OpenAustralia\TWFY\Search;

/**
 * The words the search index holds for an item's text, in order, as search/index.pl picked them out.
 *
 * Search looks words up exactly as written here, unstemmed, so changing these rules changes what every search finds.
 */
final class IndexedWords {

    /**
     * Markup that is not text: comments, then tags, declarations and processing instructions.
     *
     * A "<" not followed by a letter, "/", "!" or "?" is text, as HTML::Parser read it.
     */
    private const MARKUP = '/<!--.*?-->|<[A-Za-z\/!?][^>]*>/s';

    /**
     * The words of a piece of Hansard text.
     *
     * Each run of text between tags is read on its own: numeric entities and everything but ASCII letters and digits
     * separate words, a comma between two digits is dropped, and numbers of one or two digits are left out. Named
     * entities stay as written, so "&amp;" gives the word "amp".
     *
     * @return list<string>
     *   The words, lower case, in the order they appear.
     */
    public static function of(string $html): array {
        $words = [];
        foreach (preg_split(self::MARKUP, $html) as $text) {
            $text = preg_replace('/&#\d+;/', ' ', $text);
            $text = preg_replace('/(\d),(\d)/', '$1$2', $text);
            $text = preg_replace('/[^A-Za-z0-9]/', ' ', $text);
            foreach (preg_split('/\s+/', $text, -1, PREG_SPLIT_NO_EMPTY) as $word) {
                if (preg_match('/^\d{1,2}$/', $word) !== 1) {
                    $words[] = strtolower($word);
                }
            }
        }
        return $words;
    }

}
