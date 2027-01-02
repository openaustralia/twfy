<?php

namespace OpenAustralia\TWFY\States;

use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use OpenAustralia\TWFY\Enums\HansardType;
use OpenAustralia\TWFY\Enums\State;
use OpenAustralia\TWFY\Models\Epobject;
use OpenAustralia\TWFY\Models\Hansard;
use OpenAustralia\TWFY\Parliament\MemberProfile;
use OpenAustralia\TWFY\Parliament\Person;
use OpenAustralia\TWFY\Support\StoredText;

/**
 * What a state parliament's member said lately, for their profile and their feed.
 */
final class MemberSpeeches
{
    /**
     * A person's latest speeches, each with a link to where it was said, the topic and an extract.
     *
     * @param  Person  $person
     *                          The person.
     * @param  int  $limit
     *                      How many speeches.
     * @return Collection<int, array{url: string, title: string, date: string, iso: string, time: string|null, extract: string}>
     *                                                                                                                           The title and extract are HTML, escaped.
     */
    public static function for(Person $person, int $limit = 5): Collection
    {
        $speeches = Hansard::query()
            ->whereIn('speaker_id', $person->terms->pluck('member_id'))
            ->where('htype', HansardType::Speech->value)
            ->with('epobject')
            ->orderByDesc('hdate')
            ->orderByDesc('hpos')
            ->limit($limit)
            ->get();
        $topic = fn (Hansard $speech): int => $speech->subsection_id ?: $speech->section_id;
        $titles = Epobject::whereIn('epobject_id', $speeches->map($topic)->filter()->unique())->pluck('body', 'epobject_id');

        return $speeches->map(fn (Hansard $speech): array => [
            'url' => DayOutline::topicUrl(State::chamberForMajor($speech->major), $speech->hdate, $speech->topic).'#'.$speech->anchor,
            'title' => e(StoredText::plain((string) ($titles[$topic($speech)] ?? 'Debate'))),
            'date' => $speech->hdate->format(MemberProfile::SHORT_DATE),
            'iso' => $speech->hdate->toDateString(),
            'time' => $speech->htime,
            'extract' => e(Str::limit(StoredText::plain((string) $speech->epobject->body), 300)),
        ]);
    }
}
