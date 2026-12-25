<?php

namespace OpenAustralia\TWFY\NtImport;

use OpenAustralia\TWFY\Enums\State;
use OpenAustralia\TWFY\Parliament\StateChamber;
use OpenAustralia\TWFY\Parliament\StateChamberDefaults;

/**
 * The Legislative Assembly of the Northern Territory, the Territory's only chamber, with the numbers and name twfy
 * stores it under.
 *
 * The value is a hansard.major number. The member.house number is 9, after South Australia's 7 and 8.
 */
enum NtChamber: int implements StateChamber {

    use StateChamberDefaults;

    case LegislativeAssembly = 501;

    /**
     * {@inheritdoc}
     */
    public function number(): int {
        return 9;
    }

    /**
     * {@inheritdoc}
     */
    public function state(): State {
        return State::NorthernTerritory;
    }

    /**
     * {@inheritdoc}
     */
    public function gidPrefix(): string {
        return 'uk.org.publicwhip/ntla/';
    }

}
