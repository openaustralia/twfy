<?php

namespace OpenAustralia\TWFY\Http\Controllers;

use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;
use OpenAustralia\TWFY\Features\UserFeatures;
use OpenAustralia\TWFY\Http\Requests\SearchRequest;
use OpenAustralia\TWFY\Models\Glossary;
use OpenAustralia\TWFY\Models\Member;
use OpenAustralia\TWFY\Models\SearchQueryLog;
use OpenAustralia\TWFY\Search\HouseChoices;
use OpenAustralia\TWFY\Search\PeopleMatches;
use OpenAustralia\TWFY\Search\SearchResults;
use OpenAustralia\TWFY\Search\UseByPerson;

/**
 * Searching the debates, every parliament by default, or the parliaments and houses chosen. People with the State
 * parliaments feature off search the federal Parliament only.
 */
class SearchController {

    /**
     * The results of a search, or tips on searching when there is nothing to search for.
     */
    public function index(SearchRequest $request): View|RedirectResponse {
        $words = $request->words();
        if ($words === '' && $request->person() === null) {
            return view('search.help', ['page' => 'search_help']);
        }
        $day = $this->day($words);
        if ($day !== null) {
            return redirect()->to('/hansard/?d=' . $day);
        }

        $states = UserFeatures::enabledForCurrentUser(UserFeatures::STATE_PARLIAMENTS);
        $choices = HouseChoices::offered($states);
        $chosen = $choices->known($request->chosen());
        $engine = new \SEARCHENGINE($request->searchString());
        $engine->majors = $choices->majors($chosen);
        $available = defined('XAPIANDB') && XAPIANDB;
        [$short, $description] = $available
            ? [$engine->query_description_short(), $engine->query_description_long()]
            : [$words, ''];

        return view('search.index', [
            'page' => 'search',
            'metadata' => $this->metadata($request, $short),
            'words' => $words,
            'person' => $this->person($request),
            'description' => $description,
            'available' => $available,
            'results' => $available ? $this->results($request, $engine, $choices) : null,
            'byPerson' => $available ? $this->byPerson($request, $engine) : null,
            'postcode' => validate_postcode($words) ? $words : null,
            'choices' => $choices,
            'chosen' => $chosen,
            'filters' => $request->filters(),
            'feedQuery' => $request->searchString(),
            'order' => $request->byPerson() ? 'person' : $request->order(),
            'pageNumber' => $request->page(),
            'perPage' => SearchResults::PER_PAGE,
        ] + $this->matches($words, $request->page(), $states));
    }

    /**
     * A search's results as an RSS feed, newest first unless ?o=r. Feed searches aren't logged.
     */
    public function feed(SearchRequest $request): Response {
        abort_if($request->searchString() === '', 404);

        $choices = HouseChoices::offered(UserFeatures::enabledForCurrentUser(UserFeatures::STATE_PARLIAMENTS));
        $engine = new \SEARCHENGINE($request->searchString());
        $engine->majors = $choices->majors($choices->known($request->chosen()));
        $available = defined('XAPIANDB') && XAPIANDB;
        $short = $available ? $engine->query_description_short() : $request->words();
        $results = $available
            ? SearchResults::find($engine, $choices, $request->page(), $request->order(), $request->words(), $request->perPage(), false)
            : null;
        $query = $request->getQueryString();

        $xml = view('search.feed', [
            'short' => $short,
            'link' => url('/search/') . ($query ? '?' . $query : ''),
            'total' => $results?->total ?? 0,
            'start' => ($request->page() - 1) * $request->perPage() + 1,
            'perPage' => $request->perPage(),
            'items' => ($results?->items ?? collect())->map(fn (array $result): array => [
                'title' => $result['title'] . ' (' . $result['date']->format(SHORTDATEFORMAT) . ')',
                'link' => url($result['url']),
                'description' => ($result['speaker'] ? $result['speaker']->full_name . ': ' : '')
                    . str_replace(['<span class="hi">', '</span>'], ['<b>', '</b>'], $result['extract']),
            ]),
        ])->render();

        return response($xml, 200, ['Content-Type' => 'application/rss+xml; charset=UTF-8']);
    }

    /**
     * The day the words name, as YYYY-MM-DD, or null when they name no day.
     */
    private function day(string $words): ?string {
        $date = $words !== '' ? parse_date($words) : null;
        return $date && $date['iso'] ? $date['iso'] : null;
    }

    /**
     * The page's title and feed.
     */
    private function metadata(SearchRequest $request, string $short): array {
        $title = $request->byPerson()
            ? "Who says $short the most?"
            : 'Search: ' . $short . ($request->page() > 1 ? ' page ' . $request->page() : '');
        return ['title' => e($title), 'rss' => 'search/rss/?s=' . urlencode($request->searchString())];
    }

    /**
     * The person searched for, by their latest term.
     */
    private function person(SearchRequest $request): ?Member {
        if ($request->person() === null) {
            return null;
        }
        return Member::query()->where('person_id', $request->person())->orderByDesc('entered_house')->first();
    }

    /**
     * One page of speeches, logged unless a popup asked for it, or null when counting by person.
     */
    private function results(SearchRequest $request, \SEARCHENGINE $engine, HouseChoices $choices): ?SearchResults {
        if ($request->byPerson()) {
            return null;
        }
        $results = SearchResults::find($engine, $choices, $request->page(), $request->order(), $request->words());
        if ($request->query('pop') !== '1') {
            SearchQueryLog::query()->create([
                'query_string' => implode(' ', array_unique(explode(' ', $request->searchString()))),
                'page_number' => $request->page(),
                'count_hits' => $results->total,
                'ip_address' => ip_address(),
                'query_time' => SearchQueryLog::query()->getConnection()->raw('now()'),
            ]);
        }
        return $results;
    }

    /**
     * Who says the words the most, counting each speech once, or null when listing speeches.
     */
    private function byPerson(SearchRequest $request, \SEARCHENGINE $engine): ?UseByPerson {
        if (!$request->byPerson()) {
            return null;
        }
        $bySpeech = new \SEARCHENGINE($request->searchString() . ' groupby:speech');
        $bySpeech->majors = $engine->majors;
        return UseByPerson::find($bySpeech);
    }

    /**
     * The people and glossary entries the words match, shown on the first page only.
     */
    private function matches(string $words, int $page, bool $states): array {
        if ($words === '' || $page !== 1) {
            return ['people' => collect(), 'glossary' => collect()];
        }
        return [
            'people' => PeopleMatches::for($words, $states),
            'glossary' => Glossary::query()->where('visible', 1)->where('title', 'like', '%' . $words . '%')->orderBy('title')->get(),
        ];
    }

}
