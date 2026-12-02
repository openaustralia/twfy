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

}
