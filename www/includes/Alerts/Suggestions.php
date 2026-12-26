<?php

namespace OpenAustralia\TWFY\Alerts;

use Illuminate\Support\Collection;
use OpenAustralia\TWFY\Models\Alert;
use OpenAustralia\TWFY\Models\Member;

/**
 * People to suggest an alert for, from what others who follow the same person also follow.
 */
final class Suggestions
{
    /**
     * The people most followed by others who follow $personId, that $email doesn't follow yet.
     *
     * @return Collection<int, Member>
     *                                 Each person's latest term, at most $limit, leaving out anyone only one other follows.
     */
    public static function for(string $email, int $personId, int $limit = 5): Collection
    {
        $followers = Alert::query()->where('criteria', 'speaker:'.$personId)->select('email');
        $following = Alert::query()->where('email', $email)->select('criteria');
        $personIds = Alert::query()
            ->countedByCriteria()
            ->speakerAlerts()
            ->where('criteria', 'not like', '% %')
            ->where('criteria', '!=', 'speaker:'.$personId)
            ->whereIn('email', $followers)
            ->whereNotIn('criteria', $following)
            ->having('c', '>', 1)
            ->limit($limit)
            ->get()
            ->map(fn (Alert $alert): ?int => $alert->personId())
            ->filter();

        return $personIds
            ->map(fn (int $id): ?Member => Member::query()->where('person_id', $id)->orderByDesc('entered_house')->first())
            ->filter()
            ->values();
    }
}
