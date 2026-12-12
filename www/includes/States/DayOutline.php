<?php

namespace OpenAustralia\TWFY\States;

use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use OpenAustralia\TWFY\Enums\HansardType;
use OpenAustralia\TWFY\Models\Epobject;
use OpenAustralia\TWFY\Models\Hansard;
use OpenAustralia\TWFY\Parliament\StateChamber;
use OpenAustralia\TWFY\Support\StoredText;

/**
 * What a state parliament's sitting day was about, topic by topic.
 */
final class DayOutline {

    /**
     * The topics of a sitting day in order, each with the proceeding it belongs to, its title and how many speeches it has.
     *
     * A topic's title is its first heading, or its proceeding's name when it has none.
     *
     * @return \Illuminate\Support\Collection<int, array{number: int, sectionId: int, section: string, title: string, speeches: int}>
     *   The topics, in the order they were debated. Empty when nothing is loaded for the day.
     */
    public static function for(StateChamber $chamber, Carbon $date): Collection {
        $rows = Hansard::onDay($chamber->major(), $date->toDateString())
          ->select(['epobject_id', 'gid', 'htype', 'section_id'])
          ->orderBy('hpos')
          ->get();
        $headings = $rows->filter(fn (Hansard $row): bool => in_array($row->type, [HansardType::MajorHeading, HansardType::MinorHeading], true))->pluck('epobject_id');
        $bodies = Epobject::whereIn('epobject_id', $headings)->pluck('body', 'epobject_id');
        $text = fn (?int $id): string => $id ? StoredText::plain((string) ($bodies[$id] ?? '')) : '';

        return $rows->groupBy(fn (Hansard $row): int => $row->topic)->map(function (Collection $items, int $number) use ($text): array {
            $sectionId = $items->first(fn (Hansard $row): bool => $row->type === HansardType::MajorHeading)?->epobject_id ?? $items->first()->section_id;
            $minor = $items->first(fn (Hansard $row): bool => $row->type === HansardType::MinorHeading)?->epobject_id;

            return [
                'number' => $number,
                'sectionId' => $sectionId,
                'section' => $text($sectionId) ?: 'Proceedings',
                'title' => $text($minor) ?: $text($sectionId) ?: 'Proceedings',
                'speeches' => $items->where('htype', HansardType::Speech->value)->count(),
            ];
        })->values();
    }

    /**
     * The address of one topic of a sitting day.
     */
    public static function topicUrl(StateChamber $chamber, Carbon $date, int $topic): string {
        return route('states.topic', [$chamber->state()->value, $chamber->slug(), $date->toDateString(), $topic], false);
    }

}
