<?php

namespace OpenAustralia\TWFY\NswImport;

use Illuminate\Database\Query\Expression;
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
     *   such as "The SPEAKER".
     * @param string $electorate
     *   The electorate, or an empty string for a Legislative Council member.
     * @param \OpenAustralia\TWFY\NswImport\NswChamber $chamber
     *   The chamber the member spoke in.
     * @param string $date
     *   The sitting date, as YYYY-MM-DD.
     */
    public function ensure(int $nswId, array $names, string $electorate, NswChamber $chamber, string $date): int {
        $memberId = self::memberId($nswId, $chamber);
        $people = array_values(array_filter($names, fn (string $name): bool => !NswName::isRole($name)));
        // The text sometimes prints only part of a name, so the fullest one wins.
        usort($people, fn (string $a, string $b): int => str_word_count($b) <=> str_word_count($a));
        $parts = $people !== [] ? NswName::parse($people[0]) : ['title' => '', 'first' => '', 'last' => $this->officeName($names[0] ?? '')];

        $existing = Member::query()->toBase()->where('member_id', $memberId)->first();
        if ($existing === null) {
            $now = new Expression('NOW()');
            Member::query()->toBase()->insert([
                'member_id' => $memberId,
                'house' => $chamber->house(),
                'first_name' => $parts['first'],
                'last_name' => $parts['last'],
                'constituency' => $electorate,
                'party' => '',
                'entered_house' => $date,
                'left_house' => '9999-12-31',
                'entered_reason' => 'unknown',
                'left_reason' => 'still_in_office',
                'person_id' => self::personId($nswId),
                'title' => $parts['title'],
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            return $memberId;
        }

        $changes = [];
        if ($people !== [] && $existing->last_name !== $parts['last']) {
            $changes += ['first_name' => $parts['first'], 'last_name' => $parts['last'], 'title' => $parts['title']];
        }
        if ($existing->constituency === '' && $electorate !== '') {
            $changes['constituency'] = $electorate;
        }
        if ($date < $existing->entered_house) {
            $changes['entered_house'] = $date;
        }
        if ($changes !== []) {
            $changes['updated_at'] = new Expression('NOW()');
            Member::query()->toBase()->where('member_id', $memberId)->update($changes);
        }
        return $memberId;
    }

    /**
     * An office printed in capitals, such as "The SPEAKER", as the name to store when no person's name is known.
     */
    private function officeName(string $printed): string {
        return $printed === '' ? 'Unknown' : mb_convert_case(mb_strtolower($printed), MB_CASE_TITLE);
    }

}
