<?php

namespace OpenAustralia\TWFY\Search;

use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use OpenAustralia\TWFY\Enums\HansardType;
use OpenAustralia\TWFY\Models\Epobject;
use OpenAustralia\TWFY\Models\Hansard;

/**
 * One page of a search's results, each with what the search page shows of it.
 */
final readonly class SearchResults
{
    /**
     * How many results a page shows.
     */
    public const PER_PAGE = 20;

    /**
     * How many characters of a result's text to show, around the first word searched for.
     */
    private const EXTRACT_LENGTH = 400;

    /**
     * A page of results.
     *
     * @param  int  $total
     *                      How many results there are in all, which Xapian may estimate.
     * @param  Collection<int, array<string, mixed>>  $items
     *                                                        The results on this page, each with its item, house, parliament, title, extract and address.
     * @param  array<string, int>  $byPeriod
     *                                        How many items match in each four-month period, keyed as "2024-1".
     */
    private function __construct(public int $total, public Collection $items, public array $byPeriod = []) {}

    /**
     * Runs a search and fetches one page of its results.
     *
     * @param  \SEARCHENGINE  $engine
     *                                 The search, with the houses to look in set.
     * @param  HouseChoices  $choices
     *                                 The houses offered, which say each result's house and parliament.
     * @param  int  $page
     *                     The page, from 1.
     * @param  string  $order
     *                         "date", newest first, or "relevance".
     * @param  string  $words
     *                         What was searched for, passed on to each result's page to mark the words there.
     * @param  int  $perPage
     *                        How many results a page has.
     * @param  bool  $overTime
     *                          Whether to count the matches in each period, which only the search page shows.
     */
    public static function find(\SEARCHENGINE $engine, HouseChoices $choices, int $page, string $order, string $words, int $perPage = self::PER_PAGE, bool $overTime = true): self
    {
        $total = (int) $engine->run_count();
        if ($total <= 0) {
            return new self(0, collect());
        }
        global $xapiandb;
        $byPeriod = $overTime ? UseOverTime::count($xapiandb, $engine->xapian_query) : [];
        $engine->run_search(($page - 1) * $perPage, $perPage, $order);
        $gids = $engine->get_gids();

        $items = Hansard::query()->whereIn('gid', $gids)->with(['epobject', 'speaker'])->get()->keyBy('gid');
        $headings = Epobject::query()
            ->whereIn('epobject_id', $items->flatMap(fn (Hansard $item): array => [$item->section_id, $item->subsection_id])->filter()->unique())
            ->pluck('body', 'epobject_id');

        $results = collect($gids)
            ->map(fn (string $gid): ?Hansard => $items->get($gid))
            ->filter(fn (?Hansard $item): bool => $item !== null && $choices->house((int) $item->major) !== null)
            ->map(fn (Hansard $item): array => self::result($item, $engine, $choices, $headings, $words))
            ->values();

        return new self($total, $results, $byPeriod);
    }

    /**
     * What the page shows of one result.
     *
     * @param  Collection<int, string>  $headings
     *                                             The text of the headings the results sit under, by epobject_id.
     * @return array<string, mixed>
     *                              The result.
     */
    private static function result(Hansard $item, \SEARCHENGINE $engine, HouseChoices $choices, Collection $headings, string $words): array
    {
        $house = $choices->house((int) $item->major);
        $date = Carbon::parse($item->hdate);
        $isHeading = in_array($item->type, [HansardType::MajorHeading, HansardType::MinorHeading], true);
        $titles = match ($item->type) {
            HansardType::MajorHeading => [$item->epobject?->body],
            HansardType::MinorHeading => [$headings->get($item->section_id), $item->epobject?->body],
            default => [$headings->get($item->section_id), $headings->get($item->subsection_id)],
        };

        $text = strip_tags_tospaces((string) $item->epobject?->body);
        $start = max(0, $engine->position_of_first_word($text) - self::EXTRACT_LENGTH / 2);

        $federal = $item->major < SearchableHouses::FIRST_STATE_MAJOR;
        $url = match (true) {
            $federal => $house->proceedingUrl($date, $item).($words !== '' ? '&s='.urlencode($words) : ''),
            $item->type === HansardType::MajorHeading => $house->proceedingUrl($date, $item),
            default => $house->topicUrl($date, $item).'#'.$item->anchor,
        };

        return [
            'item' => $item,
            'date' => $date,
            'house' => $house,
            'parliament' => $choices->parliamentOf((int) $item->major),
            'title' => html_entity_decode(strip_tags(implode(': ', array_unique(array_filter($titles)))), ENT_QUOTES | ENT_HTML5) ?: 'Untitled',
            'extract' => $isHeading ? '' : $engine->highlight(trim_characters($text, $start, self::EXTRACT_LENGTH)),
            'speaker' => $item->speaker,
            'heading' => $isHeading,
            'url' => $url,
        ];
    }
}
