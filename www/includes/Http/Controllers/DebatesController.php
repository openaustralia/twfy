<?php

namespace OpenAustralia\TWFY\Http\Controllers;

use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use OpenAustralia\TWFY\Debates\DebatesHouse;
use OpenAustralia\TWFY\Debates\ExpectedSittings;
use OpenAustralia\TWFY\Debates\HeadingGroups;
use OpenAustralia\TWFY\Debates\People;
use OpenAustralia\TWFY\Debates\SittingWeek;
use OpenAustralia\TWFY\Debates\SpeechText;
use OpenAustralia\TWFY\Enums\HansardType;
use OpenAustralia\TWFY\Enums\House;
use OpenAustralia\TWFY\Http\HouseTheme;
use OpenAustralia\TWFY\Http\Requests\SittingWeekRequest;
use OpenAustralia\TWFY\Models\Epobject;
use OpenAustralia\TWFY\Models\Gidredirect;
use OpenAustralia\TWFY\Models\Hansard;
use OpenAustralia\TWFY\Models\Member;
use OpenAustralia\TWFY\Support\StoredText;

/**
 * A house's debates, at /debates/ for the House of Representatives, /senate/ for the Senate, and /debates/ with a state
 * and house for a state parliament's: a year at ?y=, a day at ?d=, or one item of them at ?id=: a proceeding, a topic or
 * a speech. With none of these, a federal house shows its busiest debates and latest year of sitting days.
 */
class DebatesController
{
    /**
     * The House of Representatives' debates, or those of the state house the address names.
     */
    public function index(SittingWeekRequest $request): View|RedirectResponse
    {
        $state = $request->state();
        if ($state === null) {
            return $this->show($request, DebatesHouse::forFederal(House::Representatives));
        }

        $houses = array_map(DebatesHouse::forChamber(...), $state->chambers());

        return $this->show($request, $request->house($houses) ?? (count($houses) === 1 ? $houses[0] : abort(404)));
    }

    /**
     * The Senate's debates.
     */
    public function senate(Request $request): View|RedirectResponse
    {
        // Old links named a Senate item as ?gid=.
        if ($request->filled('gid') && ! $request->filled('id')) {
            $query = ['id' => $request->query('gid')] + Arr::except($request->query(), ['gid']);

            return $this->movedPermanently('/senate/?'.http_build_query($query));
        }

        return $this->show($request, DebatesHouse::forFederal(House::Senate));
    }

    /**
     * A year shows the house's sitting days, a day lists its proceedings, a proceeding lists its topics, a topic shows its speeches, and a speech is shown on
     * its own.
     */
    private function show(Request $request, DebatesHouse $house): View|RedirectResponse
    {
        if ($request->filled('d') && $request->filled('c')) {
            return $this->column($request, $house);
        }
        if ($request->filled('d')) {
            return $this->day($house, (string) $request->query('d'));
        }
        if ($request->filled('y')) {
            $year = (string) $request->query('y');
            abort_unless(preg_match('/^\d{4}$/', $year) === 1, 404);

            return app(HansardController::class)->page($house, (int) $year, $house->state());
        }

        $id = (string) $request->query('id', '');
        if ($id === '') {
            return $house->state() ? $this->movedPermanently($house->yearUrl()) : $this->front($house);
        }

        $item = Hansard::where('gid', $house->gidPrefix.$id)->with('epobject')->first();
        if ($item === null) {
            $moved = $this->movedTo($house->gidPrefix.$id);
            abort_if($moved === null, 404);

            return $this->movedToItem($request, $house, $moved);
        }

        $groups = HeadingGroups::on($house, $item->hdate);
        if ($lead = $groups->lead($item->epobject_id)) {
            return $this->movedToItem($request, $house, $lead);
        }

        $section = $item->type === HansardType::MajorHeading ? $item : Hansard::with('epobject')->find($item->section_id);
        abort_if($section === null, 404);
        $date = $item->hdate;
        $sections = $this->sections($section);
        $title = $this->text($section);
        $first = $sections->first(fn (Hansard $heading): bool => $this->text($heading) === $title) ?? $section;
        $common = $this->common($house, $date) + [
            'section' => ['title' => $title, 'url' => $house->itemUrl($first->anchor)],
        ];

        if ($item->type === HansardType::MajorHeading) {
            return $this->proceeding($request, $house, $groups, $sections, $common);
        }

        return $this->topic($request, $house, $groups, $item, $common);
    }

    /**
     * Sends someone to another item, with the words or member the address asked to mark.
     */
    private function movedToItem(Request $request, DebatesHouse $house, string $id): RedirectResponse
    {
        $query = Arr::except($request->query(), ['id', 'state', 'house']);

        return $this->movedPermanently($house->itemUrl($id).($query ? '&'.http_build_query($query) : ''));
    }

    /**
     * The house's latest year of sitting days, with its busiest debates from the last week it sat.
     */
    private function front(DebatesHouse $house): View
    {
        $view = app(HansardController::class)->page($house, null);
        $rss = $house->house === House::Senate ? 'senate/senate.rss' : 'debates/debates.rss';

        return $view->with([
            'busiest' => $this->busiest($house),
            'rss' => '/'.$rss,
            'metadata' => $view->getData()['metadata'] + ['rss' => $rss],
        ]);
    }

    /**
     * The 20 topics with the most speeches in the week up to the house's latest sitting day.
     *
     * @return list<array{title: string, proceeding: string|null, date: Carbon, speeches: int, url: string}>
     *                                                                                                       The topics, the busiest first.
     */
    private function busiest(DebatesHouse $house): array
    {
        $latest = Hansard::where('major', $house->major)->max('hdate');
        if ($latest === null) {
            return [];
        }

        $counts = Hansard::where('major', $house->major)
            ->whereBetween('hdate', [Carbon::parse($latest)->subDays(7)->toDateString(), $latest])
            ->where('htype', HansardType::Speech->value)
            ->groupBy('subsection_id')
            ->select('subsection_id')
            ->selectRaw('COUNT(*) AS speeches')
            ->orderByDesc('speeches')
            ->limit(20)
            ->pluck('speeches', 'subsection_id');
        $topics = Hansard::with('epobject')->whereIn('epobject_id', $counts->keys())->get()->keyBy('epobject_id');
        $sections = Hansard::with('epobject')->whereIn('epobject_id', $topics->pluck('section_id'))->get()->keyBy('epobject_id');

        return $counts->filter(fn ($speeches, $id): bool => isset($topics[$id]))
            ->map(fn ($speeches, $id): array => [
                'title' => $this->text($topics[$id]),
                'proceeding' => $topics[$id]->type === HansardType::MinorHeading && isset($sections[$topics[$id]->section_id]) ? $this->text($sections[$topics[$id]->section_id]) : null,
                'date' => Carbon::parse($topics[$id]->hdate),
                'speeches' => (int) $speeches,
                'url' => $house->itemUrl($topics[$id]->anchor),
            ])
            ->values()
            ->all();
    }

    /**
     * Old links to a column of a day, ?d=&c=, which go to the first item in it, or to the day if it has none.
     */
    private function column(Request $request, DebatesHouse $house): RedirectResponse
    {
        $date = $this->date((string) $request->query('d'));
        $column = (string) $request->query('c');
        abort_unless(ctype_digit($column), 404);

        $first = Hansard::onDay($house->major, $date->toDateString())
            ->where('gid', 'like', $house->gidPrefix.$date->toDateString().'.'.$column.'.%')
            ->orderBy('hpos')
            ->first(['gid']);

        return $this->movedPermanently($first ? $house->itemUrl($first->anchor) : $house->dayUrl($date));
    }

    /**
     * What every page of a house's debates on a day is given.
     *
     * @return array<string, mixed>
     *                              The values, by name.
     */
    private function common(DebatesHouse $house, Carbon $date): array
    {
        return [
            'page' => match ($house->house) {
                House::Representatives => 'debates',
                House::Senate => 'lordsdebates',
                default => 'hansard',
            },
            'house' => $house,
            'theme' => HouseTheme::for($house->house),
            'date' => $date,
            'dayUrl' => $house->dayUrl($date),
            'isProof' => Hansard::onDay($house->major, $date->toDateString())->where('proof', true)->exists(),
            'week' => SittingWeek::calendarAround([$house], $house, $date, $house->state() ? null : ExpectedSittings::federal()),
        ];
    }

    /**
     * A sitting day as a contents list: each proceeding in order, with its topics, who spoke and how each began.
     *
     * @param  DebatesHouse  $house
     *                               The house.
     * @param  string  $day
     *                       The day, as YYYY-MM-DD.
     */
    private function day(DebatesHouse $house, string $day): View
    {
        $date = $this->date($day);
        $rows = Hansard::onDay($house->major, $date->toDateString())
            ->orderBy('hpos')
            ->get(['epobject_id', 'gid', 'htype', 'section_id', 'subsection_id', 'speaker_id', 'hpos']);
        abort_if($rows->isEmpty(), 404);

        $headings = $rows->whereIn('htype', [HansardType::MajorHeading->value, HansardType::MinorHeading->value]);
        $titles = Epobject::whereIn('epobject_id', $headings->pluck('epobject_id'))->pluck('body', 'epobject_id');
        $said = $rows->whereIn('htype', [HansardType::Speech->value, HansardType::Procedural->value])->groupBy('subsection_id');
        $openings = Epobject::whereIn('epobject_id', $said->map(fn (Collection $items): int => $items->first()->epobject_id))->pluck('body', 'epobject_id');
        $members = $this->members($rows);
        $groups = HeadingGroups::on($house, $date);
        $entry = function (Hansard $heading) use ($house, $titles, $said, $openings, $members, $groups): array {
            $items = $said->get($heading->epobject_id, collect());
            $speeches = $items->where('htype', HansardType::Speech->value);
            $opening = $items->isEmpty() ? '' : StoredText::plain((string) ($openings[$items->first()->epobject_id] ?? ''));

            return [
                'id' => $heading->anchor,
                'title' => $groups->title($heading->epobject_id, StoredText::plain((string) ($titles[$heading->epobject_id] ?? '')) ?: 'Proceedings'),
                'url' => $house->itemUrl($heading->anchor),
                'speeches' => $speeches->count(),
                'people' => People::from($speeches, $members),
                'opening' => Str::limit($opening, 200, '…', true),
            ];
        };
        $topics = $headings->where('htype', HansardType::MinorHeading->value)->whereNotIn('epobject_id', $groups->hidden())->groupBy('section_id');
        $sections = $headings->where('htype', HansardType::MajorHeading->value)->map(fn (Hansard $section): array => $entry($section) + [
            'topics' => $topics->get($section->epobject_id, collect())->map($entry)->values()->all(),
        ])->values()->all();

        $spoken = $rows->where('htype', HansardType::Speech->value);
        $sitting = fn (string $side): ?Carbon => ($found = Hansard::where('major', $house->major)->where('hdate', $side, $date->toDateString())->{$side === '<' ? 'max' : 'min'}('hdate')) ? Carbon::parse($found) : null;
        $link = fn (?Carbon $other): ?array => $other ? ['title' => $other->format('l j F Y'), 'url' => $house->dayUrl($other)] : null;

        return view('debates.day', $this->common($house, $date) + [
            'metadata' => ['title' => e("{$house->title()} debates: ".$date->format('j M Y'))],
            'sections' => $sections,
            'speeches' => $spoken->count(),
            'people' => People::from($spoken, $members),
            'previous' => $link($sitting('<')),
            'next' => $link($sitting('>')),
        ]);
    }

    /**
     * A proceeding, such as Bills, as a list of its topics, with who spoke in each.
     *
     * A house can take up the same proceeding several times in a day, so this gathers every heading of that name.
     * Speeches and procedural text under no topic are shown in full, in their place among the topics.
     *
     * @param  Request  $request
     *                            The request, with any member to mark.
     * @param  DebatesHouse  $house
     *                               The house.
     * @param  HeadingGroups  $groups
     *                                 The day's headings with nothing under them.
     * @param  Collection<int, Hansard>  $sections
     *                                              Every proceeding's heading that day, in order.
     * @param  array<string, mixed>  $common
     *                                        What every debate page is given.
     */
    private function proceeding(Request $request, DebatesHouse $house, HeadingGroups $groups, Collection $sections, array $common): View
    {
        $title = $common['section']['title'];
        $same = $sections->filter(fn (Hansard $heading): bool => $this->text($heading) === $title);
        $rows = Hansard::whereIn('section_id', $same->pluck('epobject_id'))
            ->whereIn('htype', [HansardType::MinorHeading->value, HansardType::Speech->value])
            ->orderBy('hpos')
            ->get(['epobject_id', 'gid', 'htype', 'subsection_id', 'speaker_id', 'hpos']);
        $headings = $rows->where('htype', HansardType::MinorHeading->value)->whereNotIn('epobject_id', $groups->hidden())->values();
        $titles = Hansard::with('epobject')->whereIn('epobject_id', $headings->pluck('epobject_id'))->get()->keyBy('epobject_id');
        $speeches = $rows->where('htype', HansardType::Speech->value)->groupBy('subsection_id');
        $members = $this->members($rows);
        $direct = Hansard::whereIn('section_id', $same->pluck('epobject_id'))
            ->whereColumn('subsection_id', 'section_id')
            ->whereIn('htype', [HansardType::Speech->value, HansardType::Procedural->value])
            ->with(['epobject', 'speaker'])
            ->orderBy('hpos')
            ->get();
        $topics = $headings->map(fn (Hansard $topic): array => [
            'hpos' => $topic->hpos,
            'title' => $groups->title($topic->epobject_id, $this->text($titles[$topic->epobject_id])),
            'url' => $house->itemUrl($topic->anchor),
            'speeches' => $speeches->get($topic->epobject_id, collect())->count(),
            'people' => People::from($speeches->get($topic->epobject_id, collect()), $members),
        ]);
        $entries = $topics->map(fn (array $topic): array => ['hpos' => $topic['hpos'], 'topic' => $topic])
            ->concat($direct->map(fn (Hansard $item): array => ['hpos' => $item->hpos, 'item' => $item]))
            ->sortBy('hpos')
            ->chunkWhile(fn (array $entry, int $key, Collection $chunk): bool => isset($entry['topic']) === isset($chunk->last()['topic']))
            ->map(fn (Collection $chunk): array => ['topics' => isset($chunk->first()['topic']), 'entries' => $chunk->pluck(isset($chunk->first()['topic']) ? 'topic' : 'item')->all()])
            ->values()
            ->all();

        $names = $sections->unique(fn (Hansard $heading): string => $this->text($heading))->values();
        $position = $names->search(fn (Hansard $heading): bool => $this->text($heading) === $title);
        $link = fn (?Hansard $heading): ?array => $heading ? ['title' => $this->text($heading), 'url' => $house->itemUrl($heading->anchor)] : null;

        return view('debates.proceeding', $common + [
            'metadata' => ['title' => e("{$house->title()}: $title: ".$common['date']->format('j M Y'))],
            'title' => $title,
            'topics' => $topics->all(),
            'entries' => $entries,
            'direct' => $direct->where('htype', HansardType::Speech->value)->count(),
            'bodies' => SpeechText::for($direct, '', $this->hasGlossary($request, $house)),
            'highlight' => $this->highlight($request),
            'topicUrl' => $common['section']['url'],
            'previous' => $position > 0 ? $link($names[$position - 1]) : null,
            'next' => $link($names->get($position + 1)),
        ]);
    }

    /**
     * Every proceeding's heading on a heading's day in its house, in order, with its text.
     *
     * @return Collection<int, Hansard>
     *                                  The headings.
     */
    private function sections(Hansard $heading): Collection
    {
        return Hansard::onDay($heading->major, $heading->hdate->toDateString())
            ->where('htype', HansardType::MajorHeading->value)
            ->with('epobject')
            ->orderBy('hpos')
            ->get();
    }

    /**
     * A topic with all its speeches, or one speech of it on its own.
     *
     * @param  Request  $request
     *                            The request, with any search words and member to mark.
     * @param  DebatesHouse  $house
     *                               The house.
     * @param  HeadingGroups  $groups
     *                                 The day's headings with nothing under them.
     * @param  Hansard  $item
     *                         The topic's heading, or the speech.
     * @param  array<string, mixed>  $common
     *                                        What every debate page is given.
     */
    private function topic(Request $request, DebatesHouse $house, HeadingGroups $groups, Hansard $item, array $common): View
    {
        $topic = $item->type === HansardType::MinorHeading ? $item : Hansard::with('epobject')->find($item->subsection_id);
        $single = $item->type !== HansardType::MinorHeading;
        $items = $single
          ? collect([$item->load('speaker')])
          : Hansard::where('subsection_id', $item->epobject_id)->with(['epobject', 'speaker'])->orderBy('hpos')->get();
        $title = $topic ? $groups->title($topic->epobject_id, $this->text($topic)) : $common['section']['title'];
        $search = (string) $request->query('s', '');
        $speech = [HansardType::Speech, HansardType::Procedural];

        return view('debates.topic', $common + [
            'metadata' => ['title' => e("{$house->title()}: $title: ".$common['date']->format('j M Y'))],
            'title' => $title,
            'topicUrl' => $topic ? $house->itemUrl($topic->anchor) : null,
            'single' => $single,
            'items' => $items,
            'bodies' => SpeechText::for($items, $search, $this->hasGlossary($request, $house)),
            'people' => People::from($items->where('htype', HansardType::Speech->value), $this->members($items)),
            'highlight' => $this->highlight($request),
            'previous' => $this->neighbour($house, $groups, $item, '<', $single ? $speech : [HansardType::MinorHeading], $single),
            'next' => $this->neighbour($house, $groups, $item, '>', $single ? $speech : [HansardType::MinorHeading], $single),
        ]);
    }

    /**
     * The item before or after another on the same day: the next proceeding, topic, or speech in the same topic.
     *
     * @param  DebatesHouse  $house
     *                               The house.
     * @param  HeadingGroups  $groups
     *                                 The day's headings with nothing under them.
     * @param  Hansard  $item
     *                         The item to start from.
     * @param  string  $side
     *                        Either '<' for the one before, or '>' for the one after.
     * @param  list<HansardType>  $types
     *                                    The kinds of item to step between.
     * @param  bool  $sameTopic
     *                           Whether to stay within the item's topic.
     * @return array{title: string, url: string}|null
     *                                                Its title, or its speaker's name for a speech, and its address. Null at the end of the day or topic.
     */
    private function neighbour(DebatesHouse $house, HeadingGroups $groups, Hansard $item, string $side, array $types, bool $sameTopic = false): ?array
    {
        $neighbour = Hansard::onDay($item->major, $item->hdate->toDateString())
            ->where('hpos', $side, $item->hpos)
            ->whereIn('htype', array_map(fn (HansardType $type): int => $type->value, $types))
            ->whereNotIn('epobject_id', $groups->hidden())
            ->when($sameTopic, fn ($query) => $query->where('subsection_id', $item->subsection_id))
            ->orderBy('hpos', $side === '<' ? 'desc' : 'asc')
            ->with(['epobject', 'speaker'])
            ->first();
        if ($neighbour === null) {
            return null;
        }

        return [
            'title' => $sameTopic ? ($neighbour->speaker?->full_name ?? 'Procedure') : $groups->title($neighbour->epobject_id, $this->text($neighbour)),
            'url' => $house->itemUrl($neighbour->anchor),
        ];
    }

    /**
     * The speakers of some speeches, by member_id.
     *
     * @param  Collection<int, Hansard>  $rows
     *                                          The speeches, and anything else, which is left out.
     * @return Collection<int, Member>
     *                                 The members.
     */
    private function members(Collection $rows): Collection
    {
        $ids = $rows->where('htype', HansardType::Speech->value)->pluck('speaker_id')->filter()->unique();

        return Member::whereIn('member_id', $ids)->get()->keyBy('member_id');
    }

    /**
     * Whose speeches to mark: a member named by ?m=, or a person searched for as speaker:N.
     *
     * @return array{member: int|null, person: int|null}
     *                                                   The member_id or person_id, either of which may be missing.
     */
    private function highlight(Request $request): array
    {
        preg_match('/speaker:(\d+)/', (string) $request->query('s', ''), $match);
        $member = (string) $request->query('m', '');

        return [
            'member' => ctype_digit($member) ? (int) $member : null,
            'person' => isset($match[1]) ? (int) $match[1] : null,
        ];
    }

    /**
     * Where an item whose gid changed went, following every change after it. Null if it is not known.
     */
    private function movedTo(string $gid): ?string
    {
        $seen = [];
        while (! isset($seen[$gid]) && ($to = Gidredirect::find($gid)?->gid_to)) {
            $seen[$gid] = true;
            $gid = $to;
        }

        return $seen === [] ? null : Str::afterLast($gid, '/');
    }

    /**
     * A 301 to a path on this site. Laravel's url() would drop the slash before a query, as in /debates/?id=.
     */
    private function movedPermanently(string $path): RedirectResponse
    {
        return redirect()->away(url('/').$path, 301);
    }

    /**
     * Whether to link glossary terms, which are about the federal Parliament. ?ug=1 turns them off.
     */
    private function hasGlossary(Request $request, DebatesHouse $house): bool
    {
        return $house->state() === null && $request->query('ug') != 1;
    }

    /**
     * A day given as YYYY-MM-DD, or a 404 if it isn't a real day.
     */
    private function date(string $day): Carbon
    {
        $date = preg_match('/^\d{4}-\d{2}-\d{2}$/', $day) === 1 ? Carbon::createFromFormat('!Y-m-d', $day) : null;
        abort_if(! $date || $date->toDateString() !== $day, 404);

        return $date;
    }

    /**
     * A heading's text, as plain text.
     */
    private function text(Hansard $heading): string
    {
        return StoredText::plain((string) $heading->epobject?->body);
    }
}
