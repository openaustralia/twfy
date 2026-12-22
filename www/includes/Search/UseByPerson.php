<?php

namespace OpenAustralia\TWFY\Search;

use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use OpenAustralia\TWFY\Models\Hansard;
use OpenAustralia\TWFY\Models\Member;

/**
 * Who says a search's words the most: how many matching speeches each person gave, and when.
 */
final readonly class UseByPerson {

    /**
     * The count.
     *
     * @param \Illuminate\Support\Collection<int, array{member: \OpenAustralia\TWFY\Models\Member, speeches: int, first: \Illuminate\Support\Carbon, last: \Illuminate\Support\Carbon}> $people
     *   Each person, most speeches first, as their latest term among the speeches.
     * @param int $unattributed
     *   Matches with no known speaker, such as headings and procedural text.
     * @param bool $limitReached
     *   Whether there were more matches than config/search.php's by_person_limit, so later ones weren't counted.
     */
    public function __construct(public Collection $people, public int $unattributed, public bool $limitReached) {
    }

    /**
     * Runs a search and counts its matches by person.
     *
     * @param \SEARCHENGINE $engine
     *   The search, grouped by speech, with the houses to look in set.
     */
    public static function find(\SEARCHENGINE $engine): self {
        if ($engine->run_count() <= 0) {
            return self::count([]);
        }
        $engine->run_search(0, self::limit(), 'date');
        return self::count($engine->get_gids());
    }

    /**
     * Counts some items by person.
     *
     * @param list<string> $gids
     *   The items matched.
     */
    public static function count(array $gids): self {
        $bySpeaker = Hansard::query()
          ->whereIn('gid', $gids)
          ->groupBy('speaker_id')
          ->select('speaker_id')
          ->selectRaw('COUNT(*) AS speeches, MIN(hdate) AS first, MAX(hdate) AS last')
          ->get()
          ->keyBy('speaker_id');
        $members = Member::query()->whereIn('member_id', $bySpeaker->keys())->with('currentOffices')->get();

        $people = $members->groupBy('person_id')
          ->map(function (Collection $terms) use ($bySpeaker): array {
              $rows = $terms->map(fn (Member $member): Hansard => $bySpeaker[$member->member_id]);
              return [
                  'member' => $terms->sortByDesc(fn (Member $member): string => $member->left_house->toDateString())->first(),
                  'speeches' => (int) $rows->sum('speeches'),
                  'first' => Carbon::parse($rows->min('first')),
                  'last' => Carbon::parse($rows->max('last')),
              ];
          })
          ->sortByDesc('speeches')
          ->values();
        $unattributed = (int) $bySpeaker->whereNotIn('speaker_id', $members->pluck('member_id'))->sum('speeches');

        return new self($people, $unattributed, count($gids) >= self::limit());
    }

    /**
     * The most speeches counted.
     */
    public static function limit(): int {
        return config('search.by_person_limit');
    }

}
