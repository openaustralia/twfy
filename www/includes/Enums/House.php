<?php

namespace OpenAustralia\TWFY\Enums;

use Illuminate\Support\Carbon;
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

    /**
     * The hansard.major its debates are stored under.
     */
    public function debatesMajor(): int {
        return match ($this) {
            self::Representatives => 1,
            self::Senate => 101,
        };
    }

    /**
     * What every gid of its debates starts with.
     */
    public function gidPrefix(): string {
        return match ($this) {
            self::Representatives => 'uk.org.publicwhip/debate/',
            self::Senate => 'uk.org.publicwhip/lords/',
        };
    }

    /**
     * The address of an item of its debates, from the end of the item's gid, such as "2026-10-29.3.1".
     */
    public function debateUrl(string $id): string {
        return match ($this) {
            self::Representatives => '/debates/',
            self::Senate => '/senate/',
        } . '?id=' . $id;
    }

    /**
     * The address of its debates on a day, as a list of what it debated.
     */
    public function dayUrl(Carbon $date): string {
        return match ($this) {
            self::Representatives => '/debates/',
            self::Senate => '/senate/',
        } . '?d=' . $date->toDateString();
    }

    /**
     * Its key in the address of the week of debates, as in /hansard/?house=senate.
     */
    public function hansardKey(): string {
        return match ($this) {
            self::Representatives => 'representatives',
            self::Senate => 'senate',
        };
    }

}
