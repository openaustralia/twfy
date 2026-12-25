<?php

namespace OpenAustralia\TWFY\Parliament;

use OpenAustralia\TWFY\Models\Member;
use OpenAustralia\TWFY\States\StateMembers;

/**
 * What every state chamber enum has in common. An upper house is a case named LegislativeCouncil, and every other
 * case is a Legislative Assembly unless the enum says otherwise in apiName().
 */
trait StateChamberDefaults {

    /**
     * The chamber whose members are stored under a member.house number, or null for any other house.
     */
    public static function fromHouse(int $house): ?self {
        return collect(self::cases())->first(fn (self $chamber): bool => $chamber->number() === $house);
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
        return $this->state()->adjective() . ' ' . $this->apiName();
    }

    /**
     * {@inheritdoc}
     */
    public function apiName(): string {
        return $this->isUpperHouse() ? 'Legislative Council' : 'Legislative Assembly';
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
    public function profileUrl(Member $member): string {
        $state = $this->state();
        return route('states.member', ['parliament' => $state->value, 'stateMember' => StateMembers::stateIdOfMember($state, $member->member_id)], false);
    }

    /**
     * {@inheritdoc}
     */
    public function slug(): string {
        return $this->isUpperHouse() ? 'council' : 'assembly';
    }

    /**
     * {@inheritdoc}
     */
    public function isUpperHouse(): bool {
        return $this->name === 'LegislativeCouncil';
    }

}
