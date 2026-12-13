<?php

namespace OpenAustralia\TWFY\Enums;

/**
 * The kinds of item in the hansard table, as hansard.htype numbers them.
 */
enum HansardType: int {

    case MajorHeading = 10;
    case MinorHeading = 11;
    case Speech = 12;
    case Procedural = 13;

}
