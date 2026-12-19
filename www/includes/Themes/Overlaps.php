<?php

namespace OpenAustralia\TWFY\Themes;

/**
 * Drops phrases that repeat a better one, so "cost of living" and "cost of living crisis" don't both take a place.
 */
final class Overlaps {

    /**
     * The phrases, best first, without any that hold, or are held in, a phrase before them.
     *
     * @template T of array{label: string}
     *
     * @param list<T> $phrases
     *   The phrases, best first.
     *
     * @return list<T>
     *   The phrases left, in the same order.
     */
    public static function remove(array $phrases): array {
        $kept = [];
        $seen = [];
        foreach ($phrases as $phrase) {
            $words = ' ' . mb_strtolower($phrase['label']) . ' ';
            foreach ($seen as $better) {
                if (str_contains($better, $words) || str_contains($words, $better)) {
                    continue 2;
                }
            }
            $seen[] = $words;
            $kept[] = $phrase;
        }
        return $kept;
    }

}
