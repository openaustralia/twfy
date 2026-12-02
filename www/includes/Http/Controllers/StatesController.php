<?php

namespace OpenAustralia\TWFY\Http\Controllers;

use Illuminate\Contracts\View\View;
use Illuminate\Support\Carbon;
use OpenAustralia\TWFY\Enums\State;
use OpenAustralia\TWFY\Models\Hansard;
use OpenAustralia\TWFY\Models\Member;
use OpenAustralia\TWFY\NswImport\NswChamber;

/**
 * Pages for the state parliaments. New South Wales is the only one so far.
 */
class StatesController {

    /**
     * The State parliaments page, with every state and territory and its houses.
     */
    public function index(): View {
        return view('states.index', ['page' => 'states', 'states' => $this->states()]);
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

    /**
     * One NSW chamber's loaded sitting days, newest first.
     */
    public function debates(string $chamber): View {
        $nsw = NswChamber::fromSlug($chamber);
        $days = Hansard::query()
          ->where('major', $nsw->value)
          ->selectRaw('hdate, COUNT(*) AS items')
          ->groupBy('hdate')
          ->orderByDesc('hdate')
          ->get()
          ->map(fn (Hansard $row): array => [
              'date' => $row->hdate,
              'items' => (int) $row->items,
              'url' => route('states.nsw.show', [$nsw->slug(), $row->hdate->toDateString()]),
          ]);

        return view('states.debates', ['page' => 'states', 'chamber' => $nsw, 'days' => $days]);
    }

    /**
     * The members now sitting in one NSW chamber.
     */
    public function members(string $chamber): View {
        $nsw = NswChamber::fromSlug($chamber);
        $members = Member::sitting()->where('house', $nsw->house())->orderBy('last_name')->orderBy('first_name')->get();

        return view('states.members', ['page' => 'states', 'chamber' => $nsw, 'members' => $members]);
    }

    /**
     * Every state and territory with its houses. A house of a state with debates loaded links to its debates and members.
     *
     * @return list<array{name: string, loaded: bool, houses: list<array{name: string, debates: string|null, members: string|null}>}>
     *   The states, in the order to list them.
     */
    private function states(): array {
        return array_map(fn (State $state): array => [
            'name' => $state->title(),
            'loaded' => $state->isLoaded(),
            'houses' => $state === State::NewSouthWales
              ? array_map(fn (NswChamber $chamber): array => [
                  'name' => $chamber->title(),
                  'debates' => route('states.nsw.debates', $chamber->slug()),
                  'members' => route('states.nsw.members', $chamber->slug()),
              ], NswChamber::cases())
              : array_map(fn (string $house): array => ['name' => $house, 'debates' => null, 'members' => null], $state->houses()),
        ], State::cases());
    }

}
