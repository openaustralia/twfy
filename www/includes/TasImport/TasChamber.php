<?php

namespace OpenAustralia\TWFY\TasImport;

use OpenAustralia\TWFY\Enums\State;
use OpenAustralia\TWFY\Models\Member;
use OpenAustralia\TWFY\Parliament\StateChamber;
use OpenAustralia\TWFY\States\StateMembers;

/**
 * The two chambers of the Parliament of Tasmania, with the numbers and names twfy stores them under.
 */
enum TasChamber: int implements StateChamber {

    case HouseOfAssembly = 801;
    case LegislativeCouncil = 802;

    /**
     * The chamber whose members are stored under a member.house number, or null for any other house.
     */
    public static function fromHouse(int $house): ?self {
        return collect(self::cases())->first(fn (self $chamber): bool => $chamber->number() === $house);
    }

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
    public function major(): int {
        return $this->value;
    }

    /**
     * {@inheritdoc}
     */
    public function title(): string {
        return 'Tasmanian ' . $this->apiName();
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
    public function memberTitle(): string {
        return 'Member';
    }

    /**
     * {@inheritdoc}
     */
    public function styleName(string $name): string {
        return $name;
    }

    /**
     * {@inheritdoc}
     */
    public function officeTitle(): string {
        return 'Member';
    }

    /**
     * {@inheritdoc}
     */
    public function hasAlerts(): bool {
        return false;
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
    public function profileUrl(Member $member): string {
        return route('states.member', ['parliament' => State::Tasmania->value, 'stateMember' => StateMembers::stateIdOfMember(State::Tasmania, $member->member_id)], false);
    }

    /**
     * {@inheritdoc}
     */
    public function slug(): string {
        return match ($this) {
            self::HouseOfAssembly => 'assembly',
            self::LegislativeCouncil => 'council',
        };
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

    /**
     * {@inheritdoc}
     */
    public function isUpperHouse(): bool {
        return $this === self::LegislativeCouncil;
    }

}
