<?php

namespace OpenAustralia\TWFY\VicImport;

/**
 * A speaker's name as the Parliament of Victoria's Hansard prints it, such as "Gabrielle DE VIETRI", with the last name
 * in capitals.
 */
final class VicName {

    /**
     * Whether a name is an office, such as "The SPEAKER", not a person's name.
     */
    public static function isOffice(string $name): bool {
        return preg_match('/^The\s/u', $name) === 1;
    }

    /**
     * The parts of a person's name. The last name is the words in capitals at the end, in title case, and the rest is
     * the first name. Some last names, such as "de Vietri", need fixing by hand in the members files.
     *
     * @return array{title: string, first: string, last: string}
     *   The parts. The Hansard prints no title.
     */
    public static function parse(string $name): array {
        $words = preg_split('/\s+/u', trim($name)) ?: [];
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
        return ['title' => '', 'first' => implode(' ', $words), 'last' => $titled];
    }

    /**
     * Whether a word is in capitals, such as "O’BRIEN".
     */
    private static function isCapitals(string $word): bool {
        return preg_match('/\p{L}/u', $word) === 1 && mb_strtoupper($word) === $word;
    }

}
