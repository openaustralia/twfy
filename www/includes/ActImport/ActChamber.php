<?php

namespace OpenAustralia\TWFY\ActImport;

use OpenAustralia\TWFY\Enums\State;
use OpenAustralia\TWFY\Parliament\StateChamber;
use OpenAustralia\TWFY\Parliament\StateChamberDefaults;

/**
 * The ACT Legislative Assembly, the Territory's only chamber, with the numbers and name twfy stores it under.
 *
 * The value is a hansard.major number. The member.house number is 15.
 */
enum ActChamber: int implements StateChamber {

    use StateChamberDefaults;

    case LegislativeAssembly = 901;

    /**
     * {@inheritdoc}
     */
    public function number(): int {
        return 15;
    }

    /**
     * {@inheritdoc}
     */
    public function state(): State {
        return State::AustralianCapitalTerritory;
    }

    /**
     * {@inheritdoc}
     */
    public function gidPrefix(): string {
        return 'uk.org.publicwhip/actla/';
    }

}
