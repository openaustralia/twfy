<?php

namespace OpenAustralia\TWFY\Http\Controllers;

use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use OpenAustralia\TWFY\Debates\DebatesHouse;
use OpenAustralia\TWFY\Debates\SittingWeek;
use OpenAustralia\TWFY\Enums\HansardType;
use OpenAustralia\TWFY\Enums\State;
use OpenAustralia\TWFY\Http\Requests\SittingWeekRequest;
use OpenAustralia\TWFY\Models\Hansard;
use OpenAustralia\TWFY\Parliament\StateChamber;
use OpenAustralia\TWFY\States\DayOutline;

/**
 * The debates of a state parliament's chamber: its sitting days, a day's contents, and each topic.
 */
class StateDebatesController
{
    /**
     * A week of a parliament's debates, every house together, or one house when the address names it.
     */
    public function week(SittingWeekRequest $request, State $parliament): View
    {
        $houses = array_map(DebatesHouse::forChamber(...), $parliament->chambers());
        $only = $request->house($houses);

        $opened = $request->week();
        $week = SittingWeek::around($houses, $only, $opened);
        $shown = $only ? [$only] : $houses;
        $title = $week?->title($parliament->parliamentName(), $shown) ?? $parliament->parliamentName().' debates';

        return view('states.week', [
            'page' => 'states',
            'metadata' => ['subtitle' => e($title)],
            'shown' => $shown,
            'parliament' => $parliament,
            'houses' => $houses,
            'only' => $only,
            'week' => $week,
            'opened' => $opened,
        ]);
    }

    /**
     * Sends a chamber's debates address to its parliament's week of debates, showing that chamber.
     */
    public function index(State $parliament, StateChamber $chamber): RedirectResponse
    {
        return redirect()->route('states.week', [$parliament->value, 'house' => $chamber->slug()]);
    }

    /**
     * A sitting day as a contents list: its proceedings, each with the topics debated under it.
     */
    public function show(State $parliament, StateChamber $chamber, Carbon $date): View
    {
        $outline = DayOutline::for($chamber, $date);
        abort_if($outline->isEmpty(), 404);

        return view('states.day', [
            'page' => 'states',
            'chamber' => $chamber,
            'date' => $date,
            'proceedings' => $outline->groupBy('sectionId')->map(fn (Collection $topics, int $id): array => [
                'id' => $id,
                'name' => $topics->first()['section'],
                'topics' => $topics->map(fn (array $topic): array => $topic + ['url' => DayOutline::topicUrl($chamber, $date, $topic['number'])])->all(),
            ])->values(),
            'isProof' => Hansard::onDay($chamber->major(), $date->toDateString())->where('proof', true)->exists(),
        ]);
    }

    /**
     * One topic of a sitting day, with its speeches, and links to the topics either side of it.
     */
    public function topic(State $parliament, StateChamber $chamber, Carbon $date, int $topic): View
    {
        $outline = DayOutline::for($chamber, $date);
        $position = $outline->search(fn (array $entry): bool => $entry['number'] === $topic);
        abort_if($position === false, 404);

        $items = Hansard::onDay($chamber->major(), $date->toDateString())
            ->where('gid', 'like', $chamber->gidPrefix().$date->toDateString().'.'.$topic.'.%')
            ->with(['epobject', 'speaker'])
            ->orderBy('hpos')
            ->get();
        $link = fn (?array $entry): ?array => $entry ? ['title' => $entry['title'], 'url' => DayOutline::topicUrl($chamber, $date, $entry['number'])] : null;

        return view('states.topic', [
            'page' => 'states',
            'chamber' => $chamber,
            'date' => $date,
            'dayUrl' => route('states.show', [$parliament->value, $chamber->slug(), $date->toDateString()], false),
            'entry' => $outline[$position],
            'previous' => $link($outline->get($position - 1)),
            'next' => $link($outline->get($position + 1)),
            'items' => $items->reject(fn (Hansard $item): bool => $item->type === HansardType::MajorHeading),
            'isProof' => $items->contains('proof', true),
        ]);
    }
}
