<?php

namespace OpenAustralia\TWFY\WaImport;

use OpenAustralia\TWFY\Enums\State;
use OpenAustralia\TWFY\Parliament\StateChamber;
use OpenAustralia\TWFY\Parliament\StateChamberDefaults;

/**
 * The two chambers of the Parliament of Western Australia, with the numbers and names twfy stores them under.
 */
enum WaChamber: int implements StateChamber {

    use StateChamberDefaults;

    case LegislativeAssembly = 701;
    case LegislativeCouncil = 702;

    /**
     * The chamber the Parliament's Hansard gives this house code: lh for the Assembly and uh for the Council.
     *
     * @throws \InvalidArgumentException
     *   When no chamber has the code.
     */
    public static function fromHouseCode(string $code): self {
        return match ($code) {
            'lh' => self::LegislativeAssembly,
            'uh' => self::LegislativeCouncil,
            default => throw new \InvalidArgumentException("Unknown Western Australian house code '$code'"),
        };
    }

    /**
     * {@inheritdoc}
     */
    public function number(): int {
        return match ($this) {
            self::LegislativeAssembly => 11,
            self::LegislativeCouncil => 12,
        };
    }

    /**
     * {@inheritdoc}
     */
    public function state(): State {
        return State::WesternAustralia;
    }

    /**
     * {@inheritdoc}
     */
    public function gidPrefix(): string {
        return match ($this) {
            self::LegislativeAssembly => 'uk.org.publicwhip/wala/',
            self::LegislativeCouncil => 'uk.org.publicwhip/walc/',
        };
    }

}
