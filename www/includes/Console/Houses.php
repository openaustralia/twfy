<?php

namespace OpenAustralia\TWFY\Console;

use OpenAustralia\TWFY\Debates\DebatesHouse;

/**
 * The houses the debate theme commands work on, which are the federal ones until the state ones are searchable.
 */
final class Houses {

    /**
     * The houses picked by key, or every one when none is picked.
     *
     * @param list<string> $keys
     *   The houses' keys, such as "senate".
     *
     * @return list<\OpenAustralia\TWFY\Debates\DebatesHouse>
     *   The houses, none when a key matches no house.
     */
    public static function chosen(array $keys): array {
        $houses = DebatesHouse::federal();
        if ($keys === []) {
            return $houses;
        }
        $chosen = array_values(array_filter($houses, fn (DebatesHouse $house): bool => in_array($house->key, $keys, true)));
        return count($chosen) === count(array_unique($keys)) ? $chosen : [];
    }

}
