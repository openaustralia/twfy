<?php

namespace OpenAustralia\TWFY\Themes;

/**
 * The words of a phrase that can tie it to another about the same thing, such as "gas" in "gas supply".
 */
final class PhraseWords {

    /**
     * Words too short or too plain to tie phrases together, beyond PhraseRank's stopwords.
     */
    private const JOINERS = ['of', 'for', 'and'];

    /**
     * The words of a phrase, in lower case and cut back to their stem, without duplicates.
     *
     * @return list<string>
     *   The stems.
     */
    public static function stems(string $phrase): array {
        $stopwords = PhraseRank::stopwords();
        $stems = [];
        foreach (preg_split('/[^\p{L}\p{N}\']+/u', mb_strtolower($phrase), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $word) {
            $word = preg_replace('/[\'’]s?$/u', '', $word);
            if (mb_strlen($word) < 3 || in_array($word, self::JOINERS, true) || isset($stopwords[$word])) {
                continue;
            }
            $stems[self::stem($word)] = true;
        }
        return array_map('strval', array_keys($stems));
    }

    /**
     * A word without its plural ending, so "reservations" and "reservation" match.
     */
    public static function stem(string $word): string {
        if (preg_match('/^(.{2,})ies$/u', $word, $match) === 1) {
            return $match[1] . 'y';
        }
        if (preg_match('/^(.{2,}(?:ss|x|z|ch|sh|s))es$/u', $word, $match) === 1) {
            return $match[1];
        }
        if (preg_match('/^(.{2,}[^su])s$/u', $word, $match) === 1) {
            return $match[1];
        }
        return $word;
    }

}
