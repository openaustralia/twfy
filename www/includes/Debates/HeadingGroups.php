<?php

namespace OpenAustralia\TWFY\Debates;

use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use OpenAustralia\TWFY\Enums\HansardType;
use OpenAustralia\TWFY\Models\Epobject;
use OpenAustralia\TWFY\Models\Hansard;
use OpenAustralia\TWFY\Support\StoredText;

/**
 * A state's sitting day's headings with nothing under them, such as a bill's name above "Second Reading Debate".
 *
 * Federal Hansard puts both in one heading, "Example Bill 2026; Second Reading", so these are shown joined the same way.
 */
final readonly class HeadingGroups
{
    /**
     * Holds the groups. Use on().
     *
     * @param  array<int, string>  $prefixes
     *                                        What goes before a heading's own text, by epobject_id.
     * @param  array<int, string>  $leads
     *                                     The id of the first heading with text after each empty one, such as "2026-10-29.3.2", by the empty one's
     *                                     epobject_id.
     */
    private function __construct(private array $prefixes, private array $leads) {}

    /**
     * A day's groups. A federal day has none.
     */
    public static function on(DebatesHouse $house, Carbon $date): self
    {
        if ($house->state() === null) {
            return new self([], []);
        }

        $rows = Hansard::onDay($house->major, $date->toDateString())->orderBy('hpos')->get(['epobject_id', 'gid', 'htype', 'section_id', 'subsection_id']);
        $withText = $rows->whereIn('htype', [HansardType::Speech->value, HansardType::Procedural->value])->pluck('subsection_id')->flip();
        $groups = $rows->where('htype', HansardType::MinorHeading->value)
            ->groupBy(fn (Hansard $heading): string => $heading->section_id.'.'.$heading->topic)
            ->map(function (Collection $headings) use ($withText): array {
                $empty = $headings->takeUntil(fn (Hansard $heading): bool => $withText->has($heading->epobject_id));

                return ['empty' => $empty, 'rest' => $headings->slice($empty->count())];
            })
            ->filter(fn (array $group): bool => $group['empty']->isNotEmpty() && $group['rest']->isNotEmpty());
        $bodies = Epobject::whereIn('epobject_id', $groups->pluck('empty')->flatten()->pluck('epobject_id'))->pluck('body', 'epobject_id');

        $prefixes = $leads = [];
        foreach ($groups as ['empty' => $empty, 'rest' => $rest]) {
            $prefix = $empty->map(fn (Hansard $heading): string => StoredText::plain((string) ($bodies[$heading->epobject_id] ?? '')).'; ')->implode('');
            foreach ($rest as $heading) {
                $prefixes[$heading->epobject_id] = $prefix;
            }
            foreach ($empty as $heading) {
                $leads[$heading->epobject_id] = $rest->first()->anchor;
            }
        }

        return new self($prefixes, $leads);
    }

    /**
     * A heading's text, after any empty headings above it.
     */
    public function title(int $id, string $text): string
    {
        return ($this->prefixes[$id] ?? '').$text;
    }

    /**
     * The id of the heading to show in place of an empty one, or null for a heading shown itself.
     */
    public function lead(int $id): ?string
    {
        return $this->leads[$id] ?? null;
    }

    /**
     * The epobject_ids of the empty headings, which have no page of their own.
     *
     * @return list<int>
     */
    public function hidden(): array
    {
        return array_keys($this->leads);
    }
}
