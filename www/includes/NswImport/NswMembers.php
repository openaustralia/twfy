<?php

namespace OpenAustralia\TWFY\NswImport;

use OpenAustralia\TWFY\Models\Member;

/**
 * Creates member rows for NSW speakers as they first appear in the Hansard.
 *
 * NSW gives every member an ID. The member_id and person_id twfy stores come from it, in a range far above the federal
 * ones, so loading the same day again finds the same rows. A member who sits in both chambers has one person_id and a
 * member_id for each chamber.
 */
class NswMembers {

    private const OFFSET = 3000000;

    /**
     * The date member.entered_house holds when it is not known, which is the column's default.
     */
    private const UNKNOWN_ENTERED = '1000-01-01';

    /**
     * The date member.left_house holds for someone still in the chamber.
     */
    private const STILL_IN_OFFICE = '9999-12-31';

    /**
     * The member_id of a NSW member's term in a chamber.
     */
    public static function memberId(int $nswId, NswChamber $chamber): int {
        return self::OFFSET + $nswId * 10 + $chamber->house() - 2;
    }

    /**
     * The person_id of a NSW member.
     */
    public static function personId(int $nswId): int {
        return self::OFFSET + $nswId;
    }

    /**
     * The NSW member id of a person_id made by personId().
     */
    public static function nswId(int $personId): int {
        return $personId - self::OFFSET;
    }

    /**
     * Whether the members files have a row for an NSW member that covers a sitting day.
     */
    public function covers(int $nswId, string $date): bool {
        return Member::where('person_id', self::personId($nswId))->coveringDate($date)->exists();
    }

    /**
     * Saves a member from the members files, replacing what is stored for them.
     *
     * @param \OpenAustralia\TWFY\NswImport\NswStint $stint
     *   The member's period in a chamber.
     */
    public function save(NswStint $stint): Member {
        $member = Member::firstOrNew(['member_id' => $stint->memberId]);
        $member->fill([
            'house' => $stint->chamber->house(),
            'person_id' => self::personId($stint->nswId),
            'title' => $stint->title,
            'first_name' => $stint->first,
            'last_name' => $stint->last,
            'constituency' => $stint->electorate,
            'party' => $stint->party,
            'entered_house' => $stint->entered ?? self::UNKNOWN_ENTERED,
            'left_house' => $stint->left ?? self::STILL_IN_OFFICE,
            'entered_reason' => $stint->enteredReason,
            'left_reason' => $stint->leftReason,
        ])->save();

        return $member;
    }

    /**
     * Returns the member_id to give a speaker's speech on a sitting day, making a row if the speaker has none.
     *
     * A person has a row for each period, so it is the one that covers the day, and the later one on a day a period
     * ends and the next begins. A speech can be read out in the other chamber, so the row is not always for the
     * chamber that sat. A member already stored is left as it is, as the files are where names and dates are kept. A
     * speaker who has no row at all gets one from what the Hansard prints, until someone adds them to the files. One
     * whose rows do not cover the day gets their latest row, and the loader reports them as missing from the files.
     *
     * @param int $nswId
     *   The NSW member ID.
     * @param list<string> $names
     *   Every way the day's Hansard printed the member's name. A person's name is used in preference to an office
     *   such as "The SPEAKER", and the fullest one wins, as the text sometimes prints only part of a name.
     * @param string $electorate
     *   The electorate, or an empty string for a Legislative Council member.
     * @param \OpenAustralia\TWFY\NswImport\NswChamber $chamber
     *   The chamber that sat.
     * @param string $date
     *   The sitting date, as YYYY-MM-DD.
     */
    public function ensure(int $nswId, array $names, string $electorate, NswChamber $chamber, string $date): int {
        $person = Member::where('person_id', self::personId($nswId))->orderByDesc('entered_house');
        $stored = (clone $person)->coveringDate($date)->first() ?? $person->first();
        if ($stored !== null) {
            return $stored->member_id;
        }

        $name = $this->name($names);
        return $this->save(new NswStint(self::memberId($nswId, $chamber), $nswId, $chamber, $name['title'], $name['first'], $name['last'], $electorate, '', null, 'unknown', null, 'still_in_office'))->member_id;
    }

    /**
     * The name the Hansard prints for a member, as a person's name or the office when there is no person's.
     *
     * @param list<string> $names
     *   Every way the day's Hansard printed the member's name.
     */
    public function printedName(array $names): string {
        $name = $this->name($names);
        return implode(' ', array_filter([$name['title'], $name['first'], $name['last']], fn (string $part): bool => $part !== ''));
    }

    /**
     * The name to store: the fullest of the names that are a person's, or the office when there is no person's.
     *
     * @param list<string> $names
     *   The names printed.
     *
     * @return array{person: bool, title: string, first: string, last: string}
     *   The parts of the name, and whether it is a person's.
     */
    private function name(array $names): array {
        $people = array_values(array_filter($names, fn (string $name): bool => !NswName::isRole($name)));
        if ($people === []) {
            $office = $names[0] ?? '';
            return ['person' => false, 'title' => '', 'first' => '', 'last' => $office === '' ? 'Unknown' : mb_convert_case(mb_strtolower($office), MB_CASE_TITLE)];
        }
        usort($people, fn (string $a, string $b): int => str_word_count($b) <=> str_word_count($a));
        return ['person' => true] + NswName::parse($people[0]);
    }

}
