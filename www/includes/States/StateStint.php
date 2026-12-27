<?php

namespace OpenAustralia\TWFY\States;

use OpenAustralia\TWFY\Parliament\StateChamber;

/**
 * One member's period in one chamber of a state parliament, as the hand-kept CSV files in the parser's data/<state>
 * folder describe it.
 */
final readonly class StateStint
{
    /**
     * Creates the stint.
     *
     * @param  int  $memberId
     *                         The stint's own id, which is its member.member_id. A member has one for each period, as the federal files do.
     * @param  int  $stateId
     *                        The member's id in the state's Hansard.
     * @param  StateChamber  $chamber
     *                                 The chamber.
     * @param  string  $title
     *                         The member's title, such as Mr or The Hon.
     * @param  string  $first
     *                         The first name, or an empty string.
     * @param  string  $last
     *                        The last name, or an empty string when nobody has filled it in yet.
     * @param  string  $electorate
     *                              The electorate, or an empty string for the Legislative Council.
     * @param  string  $party
     *                         The party, or an empty string when it is not known.
     * @param  string|null  $entered
     *                                The date the member entered the chamber as YYYY-MM-DD, or null when it is not known.
     * @param  string  $enteredReason
     *                                 Why they entered, one of member.entered_reason's values.
     * @param  string|null  $left
     *                             The date they left as YYYY-MM-DD, or null while they are still in the chamber.
     * @param  string  $leftReason
     *                              Why they left, one of member.left_reason's values.
     * @param  string|null  $dob
     *                            The date of birth as YYYY-MM-DD, or null when it is not fully known.
     */
    public function __construct(
        public int $memberId,
        public int $stateId,
        public StateChamber $chamber,
        public string $title,
        public string $first,
        public string $last,
        public string $electorate,
        public string $party,
        public ?string $entered,
        public string $enteredReason,
        public ?string $left,
        public string $leftReason,
        public ?string $dob = null,
    ) {}

    /**
     * Whether the files give the member a name yet. Members with none are not loaded.
     */
    public function isNamed(): bool
    {
        return $this->last !== '';
    }
}
