<?php

namespace OpenAustralia\TWFY\Search;

use OpenAustralia\TWFY\Enums\State;
use OpenAustralia\TWFY\Parliament\StateChamber;

/**
 * The houses whose debates search can find, and the parliament each belongs to: every federal house, and each state
 * chamber whose debates are loaded.
 */
final class SearchableHouses {

    /**
     * What the index calls the federal Parliament.
     */
    public const FEDERAL = 'federal';

    /**
     * The federal houses' hansard.major numbers are below this, and the state chambers' at or above it.
     */
    public const FIRST_STATE_MAJOR = 200;

    /**
     * The hansard.major of every loaded state chamber.
     *
     * @return list<int>
     *   The majors.
     */
    public static function stateMajors(): array {
        $majors = [];
        foreach (State::cases() as $state) {
            if (!$state->hasDebates()) {
                continue;
            }
            foreach ($state->chambers() as $chamber) {
                $majors[] = $chamber->major();
            }
        }
        return $majors;
    }

    /**
     * The parliament a house belongs to, as the index names it: "federal", or a state's code such as "nsw".
     */
    public static function parliament(int $major): string {
        $chamber = State::chamberForMajor($major);
        return $major < self::FIRST_STATE_MAJOR || !$chamber instanceof StateChamber ? self::FEDERAL : $chamber->state()->value;
    }

}
