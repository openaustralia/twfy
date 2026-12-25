<?php

namespace OpenAustralia\TWFY\VicImport;

use OpenAustralia\TWFY\Enums\State;
use OpenAustralia\TWFY\Parliament\StateChamber;
use OpenAustralia\TWFY\Parliament\StateChamberDefaults;

/**
 * The two chambers of the Parliament of Victoria, with the numbers and names twfy stores them under.
 *
 * The values are hansard.major numbers. The member.house numbers are 5 and 6, after New South Wales's 3 and 4.
 */
enum VicChamber: int implements StateChamber {

    use StateChamberDefaults;

    case LegislativeAssembly = 301;
    case LegislativeCouncil = 302;

    /**
     * The chamber the Parliament's website calls this name.
     *
     * @throws \InvalidArgumentException
     *   When no chamber has the name.
     */
    public static function fromName(string $name): self {
        return collect(self::cases())->first(fn (self $chamber): bool => $chamber->apiName() === $name)
          ?? throw new \InvalidArgumentException("Unknown Victorian chamber '$name'");
    }

    /**
     * The chamber the website's Hansard listing numbers this way: 10 for the Assembly and 20 for the Council.
     *
     * @throws \InvalidArgumentException
     *   When no chamber has the number.
     */
    public static function fromListingHouse(int $house): self {
        return match ($house) {
            10 => self::LegislativeAssembly,
            20 => self::LegislativeCouncil,
            default => throw new \InvalidArgumentException("Unknown Victorian house $house"),
        };
    }

    /**
     * {@inheritdoc}
     */
    public function number(): int {
        return match ($this) {
            self::LegislativeAssembly => 5,
            self::LegislativeCouncil => 6,
        };
    }

    /**
     * {@inheritdoc}
     */
    public function state(): State {
        return State::Victoria;
    }

    /**
     * {@inheritdoc}
     */
    public function gidPrefix(): string {
        return match ($this) {
            self::LegislativeAssembly => 'uk.org.publicwhip/vicla/',
            self::LegislativeCouncil => 'uk.org.publicwhip/viclc/',
        };
    }

}
