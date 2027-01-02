<?php

namespace OpenAustralia\TWFY\States;

use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use OpenAustralia\TWFY\Debates\DebatesHouse;
use OpenAustralia\TWFY\Enums\HansardType;
use OpenAustralia\TWFY\Enums\State;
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
        $headings = Hansard::with('epobject')->whereIn('epobject_id', $speeches->map($topic)->filter()->unique())->get()->keyBy('epobject_id');

        return $speeches->map(fn (Hansard $speech): array => [
            'url' => DebatesHouse::forChamber(State::chamberForMajor($speech->major))->itemUrl(($headings->get($topic($speech)) ?? $speech)->anchor).'#'.$speech->anchor,
            'title' => e(StoredText::plain((string) ($headings->get($topic($speech))?->epobject?->body ?? 'Debate'))),
            'date' => $speech->hdate->format(MemberProfile::SHORT_DATE),
            'iso' => $speech->hdate->toDateString(),
            'time' => $speech->htime,
            'extract' => e(Str::limit(StoredText::plain((string) $speech->epobject->body), 300)),
        ]);
    }
}
