<?php

namespace OpenAustralia\TWFY\Parliament;

/**
 * A chamber of a state parliament, as the State parliaments pages and the state Hansard loaders need to know it.
 */
interface StateChamber extends MemberHouse {

    /**
     * The hansard.major number its debates are stored under.
     */
    public function major(): int;

    /**
     * The chamber as it appears in an address, such as "assembly".
     */
    public function slug(): string;

    /**
     * The start of this chamber's gids.
     */
    public function gidPrefix(): string;

    /**
     * The chamber's name on its own, as its parliament gives it, such as "Legislative Assembly".
     */
    public function apiName(): string;

    /**
     * Whether this is its parliament's upper house.
     */
    public function isUpperHouse(): bool;

}
