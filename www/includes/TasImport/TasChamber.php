<?php

namespace OpenAustralia\TWFY\TasImport;

use OpenAustralia\TWFY\Enums\State;
use OpenAustralia\TWFY\Parliament\StateChamber;
use OpenAustralia\TWFY\Parliament\StateChamberDefaults;

/**
 * The two chambers of the Parliament of Tasmania, with the numbers and names twfy stores them under.
 */
enum TasChamber: int implements StateChamber {

    use StateChamberDefaults;

    case HouseOfAssembly = 801;
    case LegislativeCouncil = 802;

    /**
     * {@inheritdoc}
     */
    public function number(): int {
        return match ($this) {
            self::HouseOfAssembly => 13,
            self::LegislativeCouncil => 14,
        };
    }

    /**
     * {@inheritdoc}
     */
    public function apiName(): string {
        return match ($this) {
            self::HouseOfAssembly => 'House of Assembly',
            self::LegislativeCouncil => 'Legislative Council',
        };
    }

    /**
     * {@inheritdoc}
     */
    public function state(): State {
        return State::Tasmania;
    }

    /**
     * {@inheritdoc}
     */
    public function gidPrefix(): string {
        return match ($this) {
            self::HouseOfAssembly => 'uk.org.publicwhip/tasha/',
            self::LegislativeCouncil => 'uk.org.publicwhip/taslc/',
        };
    }

}
