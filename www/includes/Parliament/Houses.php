<?php

namespace OpenAustralia\TWFY\Parliament;

use OpenAustralia\TWFY\Enums\House;
use OpenAustralia\TWFY\Enums\State;

/**
 * Finds the house a member.house number stands for, whether it is a federal or a state one.
 */
final class Houses {

    /**
     * The house members with this number sit in.
     *
     * @throws \ValueError
     *   When no house has the number.
     */
    public static function for(int $number): MemberHouse {
        return self::tryFor($number) ?? throw new \ValueError("No house is numbered $number");
    }

    /**
     * The house members with this number sit in, or null when this code doesn't know the number.
     */
    public static function tryFor(int $number): ?MemberHouse {
        $federal = House::tryFrom($number);
        if ($federal !== null) {
            return $federal;
        }
        foreach (State::cases() as $state) {
            foreach ($state->chambers() as $chamber) {
                if ($chamber->number() === $number) {
                    return $chamber;
                }
            }
        }
        return null;
    }

}
