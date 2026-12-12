<?php

namespace OpenAustralia\TWFY\Enums;

use OpenAustralia\TWFY\Models\Member;
use OpenAustralia\TWFY\Parliament\MemberHouse;
use OpenAustralia\TWFY\Parliament\MemberUrls;

/**
 * The two houses of the Australian Parliament, as member.house numbers them.
 */
enum House: int implements MemberHouse {

    case Representatives = 1;
    case Senate = 2;

    /**
     * The member.house number its members are stored under.
     */
    public function number(): int {
        return $this->value;
    }

    /**
     * The personinfo key counting the debates a member spoke in over the last year.
     */
    public function debatesKey(): string {
        return match ($this) {
            self::Representatives => 'debate_sectionsspoken_inlastyear',
            self::Senate => 'Ldebate_sectionsspoken_inlastyear',
        };
    }

    /**
     * What a member of this house is called.
     */
    public function memberTitle(): string {
        return match ($this) {
            self::Representatives => 'Representative',
            self::Senate => 'Senator',
        };
    }

    /**
     * The house's name.
     */
    public function title(): string {
        return match ($this) {
            self::Representatives => 'House of Representatives',
            self::Senate => 'Senate',
        };
    }

    /**
     * {@inheritdoc}
     */
    public function styleName(string $name): string {
        return match ($this) {
            self::Representatives => "$name MP",
            self::Senate => "Senator $name",
        };
    }

    /**
     * {@inheritdoc}
     */
    public function officeTitle(): string {
        return match ($this) {
            self::Representatives => 'MP',
            self::Senate => 'Senator',
        };
    }

    /**
     * {@inheritdoc}
     */
    public function hasAlerts(): bool {
        return true;
    }

    /**
     * {@inheritdoc}
     */
    public function state(): ?State {
        return null;
    }

    /**
     * {@inheritdoc}
     */
    public function profileUrl(Member $member): string {
        return MemberUrls::profile($this, "$member->first_name $member->last_name", $member->constituency);
    }

    /**
     * The first part of the address of a member's profile.
     */
    public function profilePath(): string {
        return match ($this) {
            self::Representatives => 'mp/',
            self::Senate => 'senator/',
        };
    }

}
