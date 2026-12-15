<?php

namespace OpenAustralia\TWFY\Http\Controllers;

use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use OpenAustralia\TWFY\Debates\DebatesHouse;
use OpenAustralia\TWFY\Debates\ExpectedSittings;
use OpenAustralia\TWFY\Debates\People;
use OpenAustralia\TWFY\Debates\SittingWeek;
use OpenAustralia\TWFY\Debates\SpeechText;
use OpenAustralia\TWFY\Enums\HansardType;
use OpenAustralia\TWFY\Enums\House;
use OpenAustralia\TWFY\Http\HouseTheme;
use OpenAustralia\TWFY\Models\Gidredirect;
use OpenAustralia\TWFY\Models\Hansard;
use OpenAustralia\TWFY\Models\Member;
use OpenAustralia\TWFY\Support\StoredText;

/**
 * One item of the federal Parliament's debates, at /debates/?id= or /senate/?id=: a proceeding, a topic or a speech.
 */
class FederalDebatesController {

    /**
     * An item of the House of Representatives' debates.
     */
    public function representatives(Request $request): View|RedirectResponse {
        return $this->show($request, House::Representatives);
    }

    /**
     * An item of the Senate's debates.
     */
    public function senate(Request $request): View|RedirectResponse {
        return $this->show($request, House::Senate);
    }

    /**
     * A proceeding lists its topics, a topic shows its speeches, and a speech is shown on its own.
     */
    private function show(Request $request, House $house): View|RedirectResponse {
        $id = (string) $request->query('id', '');
        abort_if($id === '', 404);

        $item = Hansard::where('gid', $house->gidPrefix() . $id)->with('epobject')->first();
        if ($item === null) {
            $moved = $this->movedTo($house->gidPrefix() . $id);
            abort_if($moved === null, 404);
            return $this->redirect($request, $house, $moved);
        }

        $section = $item->type === HansardType::MajorHeading ? $item : Hansard::with('epobject')->find($item->section_id);
        abort_if($section === null, 404);
        $date = $item->hdate;
        $sections = $this->sections($section);
        $title = $this->text($section);
        $first = $sections->first(fn (Hansard $heading): bool => $this->text($heading) === $title) ?? $section;
        $debatesHouse = collect(DebatesHouse::federal())->firstWhere('key', $house->hansardKey());
        $common = [
            'page' => $house === House::Senate ? 'lordsdebates' : 'debates',
            'house' => $house,
            'theme' => HouseTheme::for($house),
            'date' => $date,
            'weekUrl' => route('hansard', ['house' => $house->hansardKey(), 'week' => $date->toDateString()], false),
            'section' => ['title' => $title, 'url' => $house->debateUrl($first->anchor)],
            'isProof' => Hansard::onDay($house->debatesMajor(), $date->toDateString())->where('proof', true)->exists(),
            'week' => SittingWeek::around([$debatesHouse], $debatesHouse, $date, ExpectedSittings::federal()),
            'debatesHouse' => $debatesHouse,
        ];

        if ($item->type === HansardType::MajorHeading) {
            return $this->proceeding($request, $house, $sections, $common);
        }

        return $this->topic($request, $house, $item, $common);
    }

    /**
     * A proceeding, such as Bills, as a list of its topics, with who spoke in each.
     *
     * A house can take up the same proceeding several times in a day, so this gathers every heading of that name.
     * Speeches and procedural text under no topic are shown in full, in their place among the topics.
     *
     * @param \Illuminate\Http\Request $request
     *   The request, with any member to mark.
     * @param \OpenAustralia\TWFY\Enums\House $house
     *   The house.
     * @param \Illuminate\Support\Collection<int, \OpenAustralia\TWFY\Models\Hansard> $sections
     *   Every proceeding's heading that day, in order.
     * @param array<string, mixed> $common
     *   What every debate page is given.
     */
    private function proceeding(Request $request, House $house, Collection $sections, array $common): View {
        $title = $common['section']['title'];
        $same = $sections->filter(fn (Hansard $heading): bool => $this->text($heading) === $title);
        $rows = Hansard::whereIn('section_id', $same->pluck('epobject_id'))
          ->whereIn('htype', [HansardType::MinorHeading->value, HansardType::Speech->value])
          ->orderBy('hpos')
          ->get(['epobject_id', 'gid', 'htype', 'subsection_id', 'speaker_id', 'hpos']);
        $headings = $rows->where('htype', HansardType::MinorHeading->value)->values();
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
            'title' => $this->text($titles[$topic->epobject_id]),
            'url' => $house->debateUrl($topic->anchor),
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
        $link = fn (?Hansard $heading): ?array => $heading ? ['title' => $this->text($heading), 'url' => $house->debateUrl($heading->anchor)] : null;

        return view('debates.proceeding', $common + [
            'metadata' => ['title' => e("{$house->title()}: $title: " . $common['date']->format('j M Y'))],
            'title' => $title,
            'topics' => $topics->all(),
            'entries' => $entries,
            'direct' => $direct->where('htype', HansardType::Speech->value)->count(),
            'bodies' => SpeechText::for($direct, '', $request->query('ug') != 1),
            'highlight' => $this->highlight($request),
            'topicUrl' => $common['section']['url'],
            'previous' => $position > 0 ? $link($names[$position - 1]) : null,
            'next' => $link($names->get($position + 1)),
        ]);
    }

    /**
     * Every proceeding's heading on a heading's day in its house, in order, with its text.
     *
     * @return \Illuminate\Support\Collection<int, \OpenAustralia\TWFY\Models\Hansard>
     *   The headings.
     */
    private function sections(Hansard $heading): Collection {
        return Hansard::onDay($heading->major, $heading->hdate->toDateString())
          ->where('htype', HansardType::MajorHeading->value)
          ->with('epobject')
          ->orderBy('hpos')
          ->get();
    }

    /**
     * A topic with all its speeches, or one speech of it on its own.
     *
     * @param \Illuminate\Http\Request $request
     *   The request, with any search words and member to mark.
     * @param \OpenAustralia\TWFY\Enums\House $house
     *   The house.
     * @param \OpenAustralia\TWFY\Models\Hansard $item
     *   The topic's heading, or the speech.
     * @param array<string, mixed> $common
     *   What every debate page is given.
     */
    private function topic(Request $request, House $house, Hansard $item, array $common): View {
        $topic = $item->type === HansardType::MinorHeading ? $item : Hansard::with('epobject')->find($item->subsection_id);
        $single = $item->type !== HansardType::MinorHeading;
        $items = $single
          ? collect([$item->load('speaker')])
          : Hansard::where('subsection_id', $item->epobject_id)->with(['epobject', 'speaker'])->orderBy('hpos')->get();
        $title = $topic ? $this->text($topic) : $common['section']['title'];
        $search = (string) $request->query('s', '');
        $speech = [HansardType::Speech, HansardType::Procedural];

        return view('debates.topic', $common + [
            'metadata' => ['title' => e("{$house->title()}: $title: " . $common['date']->format('j M Y'))],
            'title' => $title,
            'topicUrl' => $topic ? $house->debateUrl($topic->anchor) : null,
            'single' => $single,
            'items' => $items,
            'bodies' => SpeechText::for($items, $search, $request->query('ug') != 1),
            'people' => People::from($items->where('htype', HansardType::Speech->value), $this->members($items)),
            'highlight' => $this->highlight($request),
            'previous' => $this->neighbour($item, '<', $single ? $speech : [HansardType::MinorHeading], $single),
            'next' => $this->neighbour($item, '>', $single ? $speech : [HansardType::MinorHeading], $single),
        ]);
    }

    /**
     * The item before or after another on the same day: the next proceeding, topic, or speech in the same topic.
     *
     * @param \OpenAustralia\TWFY\Models\Hansard $item
     *   The item to start from.
     * @param string $side
     *   Either '<' for the one before, or '>' for the one after.
     * @param list<\OpenAustralia\TWFY\Enums\HansardType> $types
     *   The kinds of item to step between.
     * @param bool $sameTopic
     *   Whether to stay within the item's topic.
     *
     * @return array{title: string, url: string}|null
     *   Its title, or its speaker's name for a speech, and its address. Null at the end of the day or topic.
     */
    private function neighbour(Hansard $item, string $side, array $types, bool $sameTopic = false): ?array {
        $neighbour = Hansard::onDay($item->major, $item->hdate->toDateString())
          ->where('hpos', $side, $item->hpos)
          ->whereIn('htype', array_map(fn (HansardType $type): int => $type->value, $types))
          ->when($sameTopic, fn ($query) => $query->where('subsection_id', $item->subsection_id))
          ->orderBy('hpos', $side === '<' ? 'desc' : 'asc')
          ->with(['epobject', 'speaker'])
          ->first();
        if ($neighbour === null) {
            return null;
        }

        $house = $item->major === House::Senate->debatesMajor() ? House::Senate : House::Representatives;
        return [
            'title' => $sameTopic ? ($neighbour->speaker?->full_name ?? 'Procedure') : $this->text($neighbour),
            'url' => $house->debateUrl($neighbour->anchor),
        ];
    }

    /**
     * The speakers of some speeches, by member_id.
     *
     * @param \Illuminate\Support\Collection<int, \OpenAustralia\TWFY\Models\Hansard> $rows
     *   The speeches, and anything else, which is left out.
     *
     * @return \Illuminate\Support\Collection<int, \OpenAustralia\TWFY\Models\Member>
     *   The members.
     */
    private function members(Collection $rows): Collection {
        $ids = $rows->where('htype', HansardType::Speech->value)->pluck('speaker_id')->filter()->unique();
        return Member::whereIn('member_id', $ids)->get()->keyBy('member_id');
    }

    /**
     * Whose speeches to mark: a member named by ?m=, or a person searched for as speaker:N.
     *
     * @return array{member: int|null, person: int|null}
     *   The member_id or person_id, either of which may be missing.
     */
    private function highlight(Request $request): array {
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
    private function movedTo(string $gid): ?string {
        $seen = [];
        while (!isset($seen[$gid]) && ($to = Gidredirect::find($gid)?->gid_to)) {
            $seen[$gid] = true;
            $gid = $to;
        }
        return $seen === [] ? null : Str::afterLast($gid, '/');
    }

    /**
     * Sends a request on to another item of the same house, keeping its search words and highlighting.
     */
    private function redirect(Request $request, House $house, string $id): RedirectResponse {
        $query = Arr::except($request->query(), ['id']);
        return redirect()->away($request->getSchemeAndHttpHost() . $house->debateUrl($id) . ($query ? '&' . http_build_query($query) : ''), 301);
    }

    /**
     * A heading's text, as plain text.
     */
    private function text(Hansard $heading): string {
        return StoredText::plain((string) $heading->epobject?->body);
    }

}
