<?php

namespace OpenAustralia\TWFY\Debates;

use Illuminate\Support\Collection;
use OpenAustralia\TWFY\Models\Hansard;
use OpenAustralia\TWFY\Models\Member;

/**
 * The people who spoke in some debates, as the debate pages show their faces.
 */
final class People {

    /**
     * The people who gave some speeches, most speeches first.
     *
     * @param \Illuminate\Support\Collection<int, \OpenAustralia\TWFY\Models\Hansard> $speeches
     *   The speeches.
     * @param \Illuminate\Support\Collection<int, \OpenAustralia\TWFY\Models\Member> $members
     *   The speakers, by member_id.
     *
     * @return list<array{name: string, initials: string, photo: string|null, speeches: int}>
     *   Each person once, even when they spoke as a member of two houses.
     */
    public static function from(Collection $speeches, Collection $members): array {
        return $speeches
          ->map(fn (Hansard $speech): ?Member => $members->get($speech->speaker_id))
          ->filter()
          ->groupBy('person_id')
          ->map(fn (Collection $given): array => [
              'name' => $given->first()->full_name,
              'initials' => mb_strtoupper(mb_substr((string) $given->first()->first_name, 0, 1) . mb_substr((string) $given->first()->last_name, 0, 1)),
              'photo' => $given->first()->photo_url,
              'speeches' => $given->count(),
          ])
          ->sortByDesc('speeches')
          ->values()
          ->all();
    }

}
