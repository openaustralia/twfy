<?php

namespace OpenAustralia\TWFY\NtImport;

use OpenAustralia\TWFY\Enums\State;
use OpenAustralia\TWFY\Models\Member;
use OpenAustralia\TWFY\Parliament\StateChamber;
use OpenAustralia\TWFY\States\StateMembers;

/**
 * The Legislative Assembly of the Northern Territory, the Territory's only chamber, with the numbers and name twfy
 * stores it under.
 *
 * The value is a hansard.major number. The member.house number is 9, after South Australia's 7 and 8.
 */
enum NtChamber: int implements StateChamber {

    case LegislativeAssembly = 501;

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
        return 9;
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
        return 'Northern Territory ' . $this->apiName();
    }

    /**
     * {@inheritdoc}
     */
    public function apiName(): string {
        return 'Legislative Assembly';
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
        return State::NorthernTerritory;
    }

    /**
     * {@inheritdoc}
     */
    public function profileUrl(Member $member): string {
        return route('states.member', ['parliament' => State::NorthernTerritory->value, 'stateMember' => StateMembers::stateIdOfMember(State::NorthernTerritory, $member->member_id)], false);
    }

    /**
     * {@inheritdoc}
     */
    public function slug(): string {
        return 'assembly';
    }

    /**
     * {@inheritdoc}
     */
    public function gidPrefix(): string {
        return 'uk.org.publicwhip/ntla/';
    }

    /**
     * {@inheritdoc}
     */
    public function isUpperHouse(): bool {
        return false;
    }

}
