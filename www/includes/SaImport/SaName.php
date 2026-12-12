<?php

namespace OpenAustralia\TWFY\SaImport;

/**
 * A speaker's name as the Parliament of South Australia's Hansard prints it, such as "Ms HUTCHESSON" or
 * "The Hon. P.B. MALINAUSKAS", with a title, any initials and the last name in capitals.
 */
final class SaName {

    private const TITLE = '/^((?:(?:The\s+)?Hon\.?|Mr|Mrs|Ms|Miss|Dr|Prof|Sir|Dame)\s+)+/u';

    /**
     * The parts of a person's name. The last name is the words in capitals at the end, in title case, and the rest
     * after the title is the first name, often only initials.
     *
     * @return array{title: string, first: string, last: string}
     *   The parts, with "Hon." written "The Hon", as the members files have it.
     */
    public static function parse(string $name): array {
        $name = trim((string) preg_replace('/\s+/u', ' ', $name));
        preg_match(self::TITLE, $name, $title);
        $words = preg_split('/\s+/u', trim(mb_substr($name, mb_strlen($title[0] ?? '')))) ?: [];
        $words = array_values(array_filter($words, fn (string $word): bool => $word !== ''));
        $last = [];
        while ($words !== [] && self::isCapitals(end($words))) {
            array_unshift($last, array_pop($words));
        }
        if ($last === [] && $words !== []) {
            $last = [array_pop($words)];
        }
        $titled = mb_convert_case(mb_strtolower(implode(' ', $last)), MB_CASE_TITLE);
        // Title case leaves the letter after an apostrophe small, as in O’brien.
        $titled = (string) preg_replace_callback("/(['’])(\p{Ll})/u", fn (array $m): string => $m[1] . mb_strtoupper($m[2]), $titled);
        $written = (string) preg_replace(['/\./u', '/^(?:The )?Hon\b/u'], ['', 'The Hon'], trim($title[0] ?? ''));
        return ['title' => $written, 'first' => implode(' ', $words), 'last' => $titled];
    }

    /**
     * Whether a word is in capitals, such as "O’BRIEN". Initials such as "P.B." count as capitals too, so they are
     * told apart by their dots.
     */
    private static function isCapitals(string $word): bool {
        return preg_match('/\p{L}{2}/u', $word) === 1 && mb_strtoupper($word) === $word;
    }

}
