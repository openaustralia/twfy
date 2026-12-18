<?php

namespace OpenAustralia\TWFY\Parliament;

use OpenAustralia\TWFY\Enums\House;
use OpenAustralia\TWFY\NswImport\NswChamber;
use OpenAustralia\TWFY\NtImport\NtChamber;
use OpenAustralia\TWFY\SaImport\SaChamber;
use OpenAustralia\TWFY\VicImport\VicChamber;

/**
 * Finds the house a member.house number stands for, whether it is a federal or a state one.
 */
final class Houses {

    /**
     * The house members with this number sit in.
     *
     * @throws \ValueError
     *   When no house has the number.
     */
    public static function for(int $number): MemberHouse {
        return House::tryFrom($number) ?? NswChamber::fromHouse($number) ?? VicChamber::fromHouse($number) ?? SaChamber::fromHouse($number) ?? NtChamber::fromHouse($number) ?? throw new \ValueError("No house is numbered $number");
    }

}
