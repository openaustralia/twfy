<?php

namespace OpenAustralia\TWFY\Http\Controllers;

use Illuminate\Contracts\View\View;
use Illuminate\Support\Carbon;
use OpenAustralia\TWFY\Models\Hansard;
use OpenAustralia\TWFY\NswImport\NswChamber;

/**
 * Pages for the state parliaments. New South Wales is the only one so far.
 */
class StatesController {

    /**
     * The State parliaments page, with the NSW sitting days loaded so far.
     */
    public function index(): View {
        $days = Hansard::query()
          ->whereIn('major', array_column(NswChamber::cases(), 'value'))
          ->selectRaw('hdate, major, COUNT(*) AS items')
          ->groupBy('hdate', 'major')
          ->orderByDesc('hdate')
          ->get()
          ->groupBy(fn (Hansard $row): string => $row->hdate->toDateString())
          ->map(fn ($chambers, string $date): array => [
              'date' => Carbon::parse($date),
              'chambers' => collect(NswChamber::cases())
                ->filter(fn (NswChamber $chamber): bool => $chambers->contains('major', $chamber->value))
                ->map(fn (NswChamber $chamber): array => [
                    'name' => $chamber->title(),
                    'items' => (int) $chambers->firstWhere('major', $chamber->value)->items,
                    'url' => route('states.nsw.show', [$chamber->slug(), $date]),
                ])
                ->values(),
          ])
          ->values();

        return view('states.index', ['page' => 'states', 'days' => $days]);
    }

    /**
     * One NSW chamber's debates on a sitting day.
     */
    public function show(string $chamber, string $date): View {
        $nsw = NswChamber::fromSlug($chamber);
        $items = Hansard::onDay($nsw->value, $date)->with(['epobject', 'speaker'])->orderBy('hpos')->get();
        abort_if($items->isEmpty(), 404);

        return view('states.day', [
            'page' => 'states',
            'chamber' => $nsw->title(),
            'date' => Carbon::parse($date),
            'items' => $items,
            'isProof' => $items->contains('proof', true),
        ]);
    }

}
