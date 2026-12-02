<?php

namespace OpenAustralia\TWFY\Parliament;

/**
 * A house members sit in, federal or state, as the pages that list its members need to know it.
 */
interface MemberHouse {

    /**
     * The member.house number its members are stored under.
     */
    public function number(): int;

    /**
     * The house's name.
     */
    public function title(): string;

    /**
     * What a member of this house is called.
     */
    public function memberTitle(): string;

    /**
     * A sitting member's name as their profile's heading, such as "Senator Jane Citizen" or "Jane Citizen MP".
     */
    public function styleName(string $name): string;

    /**
     * What a member is a member "for", as in "MP for Wills" or "Senator for Victoria".
     */
    public function officeTitle(): string;

    /**
     * Whether people can sign up to be emailed when a member of this house speaks.
     */
    public function hasAlerts(): bool;

}
