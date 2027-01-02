<?php

namespace OpenAustralia\TWFY\Http\Controllers;

use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use OpenAustralia\TWFY\Enums\HansardType;
use OpenAustralia\TWFY\Enums\State;
use OpenAustralia\TWFY\Models\Hansard;
use OpenAustralia\TWFY\Parliament\StateChamber;
use OpenAustralia\TWFY\States\DayOutline;

/**
 * The debates of a state parliament's chamber: a day's contents, and each topic.
 */
class StateDebatesController
{
    /**
     * Sends a parliament's or a chamber's debates address to its year of sitting days, keeping any house and week asked for.
     */
    public function index(Request $request, State $parliament, ?StateChamber $chamber = null): RedirectResponse
    {
        return redirect()->route('hansard', array_filter([
            'state' => $parliament->value,
            'house' => $chamber?->slug() ?? $request->query('house'),
            'week' => $request->query('week'),
        ]), 301);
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
