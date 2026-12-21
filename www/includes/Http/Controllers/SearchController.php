<?php

namespace OpenAustralia\TWFY\Http\Controllers;

use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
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

        $date = $words !== '' ? parse_date($words) : null;
        if ($date && $date['iso']) {
            return redirect()->to('/hansard/?d=' . $date['iso']);
        }

        $states = UserFeatures::enabledForCurrentUser(UserFeatures::STATE_PARLIAMENTS);
        $choices = HouseChoices::offered($states);
        $chosen = $choices->known($request->chosen());

        $engine = new \SEARCHENGINE($request->searchString());
        $engine->majors = $choices->majors($chosen);
        $available = defined('XAPIANDB') && XAPIANDB;
        $byPerson = null;
        $results = null;
        if ($available && $request->byPerson()) {
            $bySpeech = new \SEARCHENGINE($request->searchString() . ' groupby:speech');
            $bySpeech->majors = $engine->majors;
            $byPerson = UseByPerson::find($bySpeech);
        } elseif ($available) {
            $results = SearchResults::find($engine, $choices, $request->page(), $request->order(), $words);
        }
        if ($results && $request->query('pop') !== '1') {
            SearchQueryLog::query()->create([
                'query_string' => implode(' ', array_unique(explode(' ', $request->searchString()))),
                'page_number' => $request->page(),
                'count_hits' => $results->total,
                'ip_address' => ip_address(),
                'query_time' => SearchQueryLog::query()->getConnection()->raw('now()'),
            ]);
        }

        $description = $available ? $engine->query_description_long() : '';
        $short = $available ? $engine->query_description_short() : $words;
        $title = $request->byPerson() ? "Who says $short the most?" : 'Search: ' . $short . ($request->page() > 1 ? ' page ' . $request->page() : '');

        return view('search.index', [
            'page' => 'search',
            'metadata' => ['title' => e($title), 'rss' => 'search/rss/?s=' . urlencode($request->searchString())],
            'words' => $words,
            'person' => $request->person() !== null ? Member::query()->where('person_id', $request->person())->orderByDesc('entered_house')->first() : null,
            'description' => $description,
            'available' => $available,
            'results' => $results,
            'byPerson' => $byPerson,
            'people' => $words !== '' && $request->page() === 1 ? PeopleMatches::for($words, $states) : collect(),
            'postcode' => validate_postcode($words) ? $words : null,
            'glossary' => $words !== '' && $request->page() === 1 ? Glossary::query()->where('visible', 1)->where('title', 'like', '%' . $words . '%')->orderBy('title')->get() : collect(),
            'choices' => $choices,
            'chosen' => $chosen,
            'filters' => $request->filters(),
            'feedQuery' => $request->searchString(),
            'order' => $request->byPerson() ? 'person' : $request->order(),
            'pageNumber' => $request->page(),
            'perPage' => SearchResults::PER_PAGE,
        ]);
    }

}
