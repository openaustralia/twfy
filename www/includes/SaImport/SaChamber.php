<?php

namespace OpenAustralia\TWFY\SaImport;

use OpenAustralia\TWFY\Enums\State;
use OpenAustralia\TWFY\Models\Member;
use OpenAustralia\TWFY\Parliament\StateChamber;
use OpenAustralia\TWFY\States\StateMembers;

/**
 * The two chambers of the Parliament of South Australia, with the numbers and names twfy stores them under.
 *
 * The values are hansard.major numbers. The member.house numbers are 7 and 8, after Victoria's 5 and 6.
 */
enum SaChamber: int implements StateChamber {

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
     * The chamber whose members are stored under a member.house number, or null for any other house.
     */
    public static function fromHouse(int $house): ?self {
        return collect(self::cases())->first(fn (self $chamber): bool => $chamber->number() === $house);
    }

    /**
     * The chamber with a slug, or null when there is none.
     */
    public static function tryFromSlug(string $slug): ?self {
        return collect(self::cases())->first(fn (self $chamber): bool => $chamber->slug() === $slug);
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
    public function major(): int {
        return $this->value;
    }

    /**
     * {@inheritdoc}
     */
    public function title(): string {
        return 'South Australian ' . $this->apiName();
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
        return State::SouthAustralia;
    }

    /**
     * {@inheritdoc}
     */
    public function profileUrl(Member $member): string {
        return route('states.member', ['parliament' => State::SouthAustralia->value, 'stateMember' => StateMembers::stateIdOfMember(State::SouthAustralia, $member->member_id)], false);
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
            self::HouseOfAssembly => 'uk.org.publicwhip/saha/',
            self::LegislativeCouncil => 'uk.org.publicwhip/salc/',
        };
    }

    /**
     * {@inheritdoc}
     */
    public function isUpperHouse(): bool {
        return $this === self::LegislativeCouncil;
    }

}
