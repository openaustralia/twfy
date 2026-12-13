<?php

namespace OpenAustralia\TWFY\NswImport;

/**
 * A speaker's name as the NSW Hansard prints it, such as "Mr NATHAN HAGARTY" or "Ms STEPHANIE DI PASQUA".
 */
class NswName {

    private const TITLES = '/^(The Hon\.?|Hon\.?|Mr|Mrs|Ms|Miss|Mx|Dr|Prof\.?|Professor|Rev\.?|Reverend|Sir|Dame)\s+/iu';

    private const ROLE = '/^(the\s+)?((acting|deputy|temporary|assistant)\s+)*(speaker|president|chair(man)?)\b/iu';

    /**
     * Splits a printed name into title, first name and last name, with the capitals fixed.
     *
     * The last name is everything after the first word, so "STEPHANIE DI PASQUA" gives "Di Pasqua".
     *
     * @return array{title: string, first: string, last: string}
     *   The parts. A name with one word has no first name.
     */
    public static function parse(string $printed): array {
        $name = trim((string) preg_replace('/\s+/u', ' ', $printed));
        $titles = [];
        while (preg_match(self::TITLES, $name, $match)) {
            $titles[] = rtrim($match[1], '.');
            $name = substr($name, strlen($match[0]));
        }
        $words = $name === '' ? [] : explode(' ', $name, 2);
        $first = count($words) === 2 ? $words[0] : '';
        $last = $words[1] ?? $words[0] ?? '';
        return [
            'title' => implode(' ', $titles),
            'first' => self::fixCase($first),
            'last' => self::fixCase($last),
        ];
    }

    /**
     * True for a name that is an office, such as "The SPEAKER", not a person.
     */
    public static function isRole(string $printed): bool {
        return (bool) preg_match(self::ROLE, trim($printed));
    }

    /**
     * Lowercases words that are all capitals, and leaves mixed-case words such as McGIRR alone.
     */
    private static function fixCase(string $text): string {
        return (string) preg_replace_callback('/[\p{L}\'\-]+/u', function (array $match): string {
            $word = $match[0];
            if ($word !== mb_strtoupper($word)) {
                return $word;
            }
            return (string) preg_replace_callback('/\p{L}+/u', fn (array $part): string => mb_convert_case($part[0], MB_CASE_TITLE), $word);
        }, $text);
    }

}
