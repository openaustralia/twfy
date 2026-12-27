<?php

namespace OpenAustralia\TWFY\Alerts;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use OpenAustralia\TWFY\Models\Alert;
use OpenAustralia\TWFY\Models\Member;

/**
 * People to suggest an alert for, from what others who follow the same person also follow.
 */
final class Suggestions
{
    /**
     * The people sitting now who are most followed by others who follow $personId, that $email doesn't follow yet.
     *
     * @param  string|null  $email
     *                              Null for an address nobody has shown is theirs, as leaving people out would say who it follows.
     * @return Collection<int, Member>
     *                                 Each person's latest term, at most $limit, leaving out anyone only one other follows.
     */
    public static function for(?string $email, int $personId, int $limit = 5): Collection
    {
        $followers = Alert::query()->where('criteria', 'speaker:'.$personId)->select('email');
        $personIds = Alert::query()
            ->countedByCriteria()
            ->speakerAlerts()
            ->where('criteria', 'not like', '% %')
            ->where('criteria', '!=', 'speaker:'.$personId)
            ->whereIn('criteria', Member::query()->sitting()->where('left_reason', '!=', 'unknown')->selectRaw("CONCAT('speaker:', person_id)"))
            ->whereIn('email', $followers)
            ->when($email !== null, fn (Builder $query) => $query->whereNotIn('criteria', Alert::query()->where('email', $email)->select('criteria')))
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
