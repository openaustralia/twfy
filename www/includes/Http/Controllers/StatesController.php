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
use OpenAustralia\TWFY\Parliament\SpeakingRecord;
use Symfony\Component\HttpFoundation\Response;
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
     * One NSW chamber's sitting day as a contents list: its proceedings, each with the topics debated under it.
     */
    public function show(string $chamber, string $date): View {
        $nsw = NswChamber::fromSlug($chamber);
        $outline = $this->outline($nsw, $date);
        abort_if($outline->isEmpty(), 404);

        return view('states.day', [
            'page' => 'states',
            'chamber' => $nsw,
            'date' => Carbon::parse($date),
            'proceedings' => $outline->groupBy('sectionId')->map(fn (Collection $topics): array => [
                'name' => $topics->first()['section'],
                'topics' => $topics->map(fn (array $topic): array => $topic + ['url' => $this->topicUrl($nsw, $date, $topic['number'])])->all(),
            ])->values(),
            'isProof' => Hansard::onDay($nsw->value, $date)->where('proof', true)->exists(),
        ]);
    }

    /**
     * One topic of a NSW chamber's sitting day, with its speeches, and links to the topics either side of it.
     */
    public function topic(string $chamber, string $date, int $topic): View {
        $nsw = NswChamber::fromSlug($chamber);
        $outline = $this->outline($nsw, $date);
        $position = $outline->search(fn (array $entry): bool => $entry['number'] === $topic);
        abort_if($position === false, 404);

        $items = Hansard::onDay($nsw->value, $date)
          ->where('gid', 'like', $nsw->gidPrefix() . $date . '.' . $topic . '.%')
          ->with(['epobject', 'speaker'])
          ->orderBy('hpos')
          ->get();
        $link = fn (?array $entry): ?array => $entry ? ['title' => $entry['title'], 'url' => $this->topicUrl($nsw, $date, $entry['number'])] : null;

        return view('states.topic', [
            'page' => 'states',
            'chamber' => $nsw,
            'date' => Carbon::parse($date),
            'dayUrl' => route('states.nsw.show', [$nsw->slug(), $date], false),
            'entry' => $outline[$position],
            'previous' => $link($outline->get($position - 1)),
            'next' => $link($outline->get($position + 1)),
            'items' => $items->reject(fn (Hansard $item): bool => $item->type === HansardType::MajorHeading),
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
        $person = $this->person($nswId);
        $house = $person->latest()->memberHouse();
        $profile = new MemberProfile($person);

        return view('states.member', [
            'page' => 'states',
            // The legacy layout prints the title as it is, and builds the feed's link from a path with no leading slash.
            'metadata' => ['subtitle' => e($profile->pageTitle()), 'rss' => ltrim(route('states.nsw.member.feed', $nswId, false), '/')],
            'profile' => $profile,
            'history' => new ServiceHistory($person),
            'person' => $person,
            'house' => $house,
            'theme' => HouseTheme::for($house),
            'photo' => null,
            'speaking' => SpeakingRecord::for($person),
            'feed' => route('states.nsw.member.feed', $nswId, false),
            'back' => ['url' => route('states.nsw.members', $house->slug(), false), 'label' => 'All ' . $house->title() . ' members'],
            'speeches' => $this->recentSpeeches($person),
        ]);
    }

    /**
     * One NSW member's latest speeches as an RSS feed.
     */
    public function feed(int $nswId): Response {
        $person = $this->person($nswId);
        $profile = new MemberProfile($person);
        $items = $this->recentSpeeches($person, 20)->map(fn (array $speech): array => [
            'title' => $speech['title'],
            'extract' => $speech['extract'],
            'link' => url($speech['url']),
            'published' => Carbon::parse($speech['iso'] . ' ' . ($speech['time'] ?: '00:00:00'), 'Australia/Sydney')->toRfc2822String(),
        ]);
        $xml = view('states.feed', [
            'title' => $profile->name() . "'s recent appearances (OpenAustralia.org)",
            'link' => url($person->latest()->profile_url),
            'self' => url(route('states.nsw.member.feed', $nswId, false)),
            'items' => $items,
        ])->render();

        return response($xml, 200, ['Content-Type' => 'application/rss+xml; charset=UTF-8']);
    }

    /**
     * The NSW member with an id the NSW Parliament gives, who must have sat in a NSW chamber.
     */
    private function person(int $nswId): Person {
        $person = Person::find(NswMembers::personId($nswId));
        abort_if($person === null || !$person->latest()->memberHouse() instanceof NswChamber, 404);

        return $person;
    }

    /**
     * A person's latest speeches, each with a link to where it was said, the topic and an extract.
     *
     * @param \OpenAustralia\TWFY\Parliament\Person $person
     *   The person.
     * @param int $limit
     *   How many speeches.
     *
     * @return \Illuminate\Support\Collection<int, array{url: string, title: string, date: string, iso: string, time: string|null, extract: string}>
     *   The title and extract are HTML, escaped.
     */
    private function recentSpeeches(Person $person, int $limit = 5): Collection {
        $speeches = Hansard::query()
          ->whereIn('speaker_id', $person->terms->pluck('member_id'))
          ->where('htype', HansardType::Speech->value)
          ->with('epobject')
          ->orderByDesc('hdate')
          ->orderByDesc('hpos')
          ->limit($limit)
          ->get();
        $topic = fn (Hansard $speech): int => $speech->subsection_id ?: $speech->section_id;
        $titles = Epobject::whereIn('epobject_id', $speeches->map($topic)->filter()->unique())->pluck('body', 'epobject_id');

        return $speeches->map(fn (Hansard $speech): array => [
            'url' => $this->topicUrl(NswChamber::from($speech->major), $speech->hdate->toDateString(), $speech->topic) . '#' . $speech->anchor,
            'title' => e($this->plainText((string) ($titles[$topic($speech)] ?? 'Debate'))),
            'date' => $speech->hdate->format(MemberProfile::SHORT_DATE),
            'iso' => $speech->hdate->toDateString(),
            'time' => $speech->htime,
            'extract' => e(Str::limit($this->plainText((string) $speech->epobject->body), 300)),
        ]);
    }

    /**
     * The topics of a sitting day in order, each with the proceeding it belongs to, its title and how many speeches it has.
     *
     * A topic's title is its first heading, or its proceeding's name when it has none.
     *
     * @return \Illuminate\Support\Collection<int, array{number: int, sectionId: int, section: string, title: string, speeches: int}>
     *   The topics, in the order they were debated.
     */
    private function outline(NswChamber $nsw, string $date): Collection {
        $rows = Hansard::onDay($nsw->value, $date)
          ->select(['epobject_id', 'gid', 'htype', 'section_id'])
          ->orderBy('hpos')
          ->get();
        $headings = $rows->filter(fn (Hansard $row): bool => in_array($row->type, [HansardType::MajorHeading, HansardType::MinorHeading], true))->pluck('epobject_id');
        $bodies = Epobject::whereIn('epobject_id', $headings)->pluck('body', 'epobject_id');
        $text = fn (?int $id): string => $id ? $this->plainText((string) ($bodies[$id] ?? '')) : '';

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
    private function topicUrl(NswChamber $nsw, string $date, int $topic): string {
        return route('states.nsw.topic', [$nsw->slug(), $date, $topic], false);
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
