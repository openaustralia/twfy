<?php

namespace OpenAustralia\TWFY\SaImport;

use OpenAustralia\TWFY\Enums\State;
use OpenAustralia\TWFY\Parliament\StateChamber;
use OpenAustralia\TWFY\Parliament\StateChamberDefaults;

/**
 * The two chambers of the Parliament of South Australia, with the numbers and names twfy stores them under.
 *
 * The values are hansard.major numbers. The member.house numbers are 7 and 8, after Victoria's 5 and 6.
 */
enum SaChamber: int implements StateChamber {

    use StateChamberDefaults;

    case HouseOfAssembly = 401;
    case LegislativeCouncil = 402;

    /**
     * The chamber the Parliament's website calls this name.
     *
     * @throws \InvalidArgumentException
     *   When no chamber has the name.
     */
    public static function fromName(string $name): self {
        return collect(self::cases())->first(fn (self $chamber): bool => $chamber->apiName() === $name)
          ?? throw new \InvalidArgumentException("Unknown South Australian chamber '$name'");
    }

    /**
     * The chamber the Hansard API gives this house code: lh for the Assembly and uh for the Council.
     *
     * @throws \InvalidArgumentException
     *   When no chamber has the code.
     */
    public static function fromHouseCode(string $code): self {
        return match ($code) {
            'lh' => self::HouseOfAssembly,
            'uh' => self::LegislativeCouncil,
            default => throw new \InvalidArgumentException("Unknown South Australian house code '$code'"),
        };
    }

    /**
     * {@inheritdoc}
     */
    public function number(): int {
        return match ($this) {
            self::HouseOfAssembly => 7,
            self::LegislativeCouncil => 8,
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
        return State::SouthAustralia;
    }

    /**
     * {@inheritdoc}
     */
    public function gidPrefix(): string {
        return match ($this) {
            self::HouseOfAssembly => 'uk.org.publicwhip/saha/',
            self::LegislativeCouncil => 'uk.org.publicwhip/salc/',
        };
    }

}
