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
     * The NSW chambers as they appear in an address.
     *
     * @var array<string, \OpenAustralia\TWFY\NswImport\NswChamber>
     */
    private const CHAMBERS = [
        'assembly' => NswChamber::LegislativeAssembly,
        'council' => NswChamber::LegislativeCouncil,
    ];

    /**
     * The State parliaments page, with the NSW sitting days loaded so far.
     */
    public function index(): View {
        $rows = Hansard::query()
          ->whereIn('major', array_map(fn (NswChamber $chamber): int => $chamber->value, self::CHAMBERS))
          ->selectRaw('hdate, major, COUNT(*) AS items')
          ->groupBy('hdate', 'major')
          ->orderByDesc('hdate')
          ->get();

        $days = $rows->groupBy(fn (Hansard $row): string => $row->hdate->toDateString())->map(function ($chambers, string $date): array {
            $links = [];
            foreach (self::CHAMBERS as $key => $chamber) {
                $row = $chambers->firstWhere('major', $chamber->value);
                if ($row !== null) {
                    $links[] = ['name' => $chamber->title(), 'items' => (int) $row->items, 'url' => route('states.nsw.show', [$key, $date])];
                }
            }
            return ['date' => Carbon::parse($date), 'chambers' => $links];
        })->values();

        return view('states.index', ['page' => 'states', 'days' => $days]);
    }

    /**
     * One NSW chamber's debates on a sitting day.
     */
    public function show(string $chamber, string $date): View {
        $nsw = self::CHAMBERS[$chamber] ?? abort(404);
        $items = Hansard::query()
          ->with(['epobject', 'speaker'])
          ->where('major', $nsw->value)
          ->whereDate('hdate', $date)
          ->orderBy('hpos')
          ->get();
        if ($items->isEmpty()) {
            abort(404);
        }

        return view('states.day', [
            'page' => 'states',
            'chamber' => $nsw->title(),
            'date' => Carbon::parse($date),
            'items' => $items,
            'isProof' => $items->contains('proof', true),
        ]);
    }

}
