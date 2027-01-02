<?php

namespace OpenAustralia\TWFY\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use OpenAustralia\TWFY\Debates\DebatesHouse;
use OpenAustralia\TWFY\Enums\HansardType;
use OpenAustralia\TWFY\Enums\State;
use OpenAustralia\TWFY\Models\Hansard;
use OpenAustralia\TWFY\Parliament\StateChamber;

/**
 * The old addresses of state debates, which go to the pages they share with federal ones.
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
     * Sends a sitting day to its page.
     */
    public function show(State $parliament, StateChamber $chamber, Carbon $date): RedirectResponse
    {
        return $this->movedPermanently(DebatesHouse::forChamber($chamber)->dayUrl($date));
    }

    /**
     * Sends a topic to its first subheading, which has its own page, or to its proceeding if it has none.
     */
    public function topic(State $parliament, StateChamber $chamber, Carbon $date, int $topic): RedirectResponse
    {
        $items = Hansard::onDay($chamber->major(), $date->toDateString())
            ->where('gid', 'like', $chamber->gidPrefix().$date->toDateString().'.'.$topic.'.%')
            ->orderBy('hpos')
            ->get(['epobject_id', 'gid', 'htype', 'section_id']);
        abort_if($items->isEmpty(), 404);

        $heading = $items->firstWhere('htype', HansardType::MinorHeading->value)
            ?? $items->firstWhere('htype', HansardType::MajorHeading->value)
            ?? Hansard::find($items->first()->section_id)
            ?? $items->first();

        return $this->movedPermanently(DebatesHouse::forChamber($chamber)->itemUrl($heading->anchor));
    }

    /**
     * A 301 to a path on this site. Laravel's url() would drop the slash before a query, as in /debates/?id=.
     */
    private function movedPermanently(string $path): RedirectResponse
    {
        return redirect()->away(url('/').$path, 301);
    }
}
