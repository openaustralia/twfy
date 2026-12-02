<?php

namespace OpenAustralia\TWFY\Http\Controllers;

use Illuminate\Contracts\View\View;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use OpenAustralia\TWFY\Enums\HansardType;
use OpenAustralia\TWFY\Enums\State;
use OpenAustralia\TWFY\Http\CsvDownload;
use OpenAustralia\TWFY\Http\HouseTheme;
use OpenAustralia\TWFY\Http\Requests\MemberListRequest;
use OpenAustralia\TWFY\Models\Epobject;
use OpenAustralia\TWFY\Models\Hansard;
use OpenAustralia\TWFY\Models\Member;
use OpenAustralia\TWFY\NswImport\NswChamber;
use OpenAustralia\TWFY\NswImport\NswMembers;
use OpenAustralia\TWFY\Parliament\MemberProfile;
use OpenAustralia\TWFY\Parliament\Person;
use OpenAustralia\TWFY\Parliament\ServiceHistory;
use Symfony\Component\HttpFoundation\StreamedResponse;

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
     * The members now sitting in one NSW chamber, which can be searched, filtered by party and sorted, as a page or, with
     * ?f=csv, as a spreadsheet.
     */
    public function members(MemberListRequest $request, string $chamber): View|StreamedResponse {
        $nsw = NswChamber::fromSlug($chamber);
        $order = $request->order();
        $members = Member::sittingList($nsw, $order, $request->search(), $request->party());

        if ($request->wantsCsv()) {
            return CsvDownload::response(
                'nsw-' . $nsw->slug() . '-members.csv',
                ['Person ID', 'Name', 'Party', 'Electorate'],
                $members->map(fn (Member $member): array => [$member->person_id, ucfirst($member->full_name), $member->party_label, $member->display_constituency]),
            );
        }

        return view('states.members', [
            'page' => 'states',
            'house' => $nsw,
            'theme' => HouseTheme::forState(State::NewSouthWales),
            'members' => $members,
            'order' => $order,
            'search' => $request->search(),
            'party' => $request->party(),
            'parties' => Member::sittingParties($nsw),
            'filters' => $request->filters(),
            'orderParameters' => $request->orderParameters(),
        ]);
    }

    /**
     * One NSW member's profile, found by the id the NSW Parliament gives them, with their latest speeches.
     */
    public function member(int $nswId): View {
        $person = Person::find(NswMembers::personId($nswId));
        abort_if($person === null || !$person->latest()->memberHouse() instanceof NswChamber, 404);

        $house = $person->latest()->memberHouse();
        $profile = new MemberProfile($person);

        return view('states.member', [
            'page' => 'states',
            // The legacy layout prints the title as it is.
            'metadata' => ['subtitle' => e($profile->pageTitle())],
            'profile' => $profile,
            'history' => new ServiceHistory($person),
            'person' => $person,
            'house' => $house,
            'theme' => HouseTheme::for($house),
            'photo' => null,
            'back' => ['url' => route('states.nsw.members', $house->slug(), false), 'label' => 'All ' . $house->title() . ' members'],
            'speeches' => $this->recentSpeeches($person),
        ]);
    }

    /**
     * A person's latest speeches, each with a link to where it was said, the topic and an extract.
     *
     * @return \Illuminate\Support\Collection<int, array{url: string, title: string, date: string, iso: string, extract: string}>
     *   The title and extract are HTML, escaped.
     */
    private function recentSpeeches(Person $person): Collection {
        $speeches = Hansard::query()
          ->whereIn('speaker_id', $person->terms->pluck('member_id'))
          ->where('htype', HansardType::Speech->value)
          ->with('epobject')
          ->orderByDesc('hdate')
          ->orderByDesc('hpos')
          ->limit(5)
          ->get();
        $topic = fn (Hansard $speech): int => $speech->subsection_id ?: $speech->section_id;
        $titles = Epobject::whereIn('epobject_id', $speeches->map($topic)->filter()->unique())->pluck('body', 'epobject_id');

        return $speeches->map(fn (Hansard $speech): array => [
            'url' => route('states.nsw.show', [NswChamber::from($speech->major)->slug(), $speech->hdate->toDateString()], false) . '#' . $speech->anchor,
            'title' => e($this->plainText((string) ($titles[$topic($speech)] ?? 'Debate'))),
            'date' => $speech->hdate->format(MemberProfile::SHORT_DATE),
            'iso' => $speech->hdate->toDateString(),
            'extract' => e(Str::limit($this->plainText((string) $speech->epobject->body), 300)),
        ]);
    }

    /**
     * Stored HTML as plain text.
     */
    private function plainText(string $html): string {
        return trim((string) preg_replace('/\s+/', ' ', html_entity_decode(strip_tags($html))));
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
                  'name' => $chamber->apiName(),
                  'debates' => route('states.nsw.debates', $chamber->slug()),
                  'members' => route('states.nsw.members', $chamber->slug()),
              ], NswChamber::cases())
              : array_map(fn (string $house): array => ['name' => $house, 'debates' => null, 'members' => null], $state->houses()),
        ], State::cases());
    }

}
