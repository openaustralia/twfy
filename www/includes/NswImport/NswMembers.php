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
     * Makes sure a member row exists for a speaker, and returns its member_id.
     *
     * @param int $nswId
     *   The NSW member ID.
     * @param list<string> $names
     *   Every way the day's Hansard printed the member's name. A person's name is used in preference to an office
     *   such as "The SPEAKER", and the fullest one wins, as the text sometimes prints only part of a name.
     * @param string $electorate
     *   The electorate, or an empty string for a Legislative Council member.
     * @param \OpenAustralia\TWFY\NswImport\NswChamber $chamber
     *   The chamber the member spoke in.
     * @param string $date
     *   The sitting date, as YYYY-MM-DD.
     */
    public function ensure(int $nswId, array $names, string $electorate, NswChamber $chamber, string $date): int {
        $name = $this->name($names);
        $member = Member::firstOrNew(['member_id' => self::memberId($nswId, $chamber)]);

        if (!$member->exists) {
            $member->fill([
                'house' => $chamber->house(),
                'party' => '',
                'left_house' => '9999-12-31',
                'entered_reason' => 'unknown',
                'left_reason' => 'still_in_office',
                'person_id' => self::personId($nswId),
            ]);
        }
        if (!$member->exists || $this->replacesName($member, $name)) {
            $member->fill(['title' => $name['title'], 'first_name' => $name['first'], 'last_name' => $name['last']]);
        }
        if ($electorate !== '' && ($member->constituency ?? '') === '') {
            $member->constituency = $electorate;
        }
        if (!$member->exists || $date < $member->entered_house->toDateString()) {
            $member->entered_house = $date;
        }
        $member->save();

        return $member->member_id;
    }

    /**
     * Whether a printed name should replace the one stored.
     *
     * An office never replaces a person's name, and a shorter form, such as a surname alone, never takes away a first
     * name already stored.
     *
     * @param \OpenAustralia\TWFY\Models\Member $member
     *   The stored member.
     * @param array{person: bool, title: string, first: string, last: string} $name
     *   The printed name's parts.
     */
    private function replacesName(Member $member, array $name): bool {
        return $name['person'] && ($name['first'] !== '' || ($member->first_name ?? '') === '');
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
