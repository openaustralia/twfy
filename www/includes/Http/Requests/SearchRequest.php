<?php

namespace OpenAustralia\TWFY\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * What a search can ask for: words, a person, a page, an order and the parliaments or houses to look in. Old links'
 * section= and groupby= still work, as the search engine reads them as part of the words.
 */
class SearchRequest extends FormRequest
{
    /**
     * Each order of results, and the ?o= that asks for it.
     */
    public const ORDERS = ['date' => null, 'relevance' => 'r', 'person' => 'p'];

    /**
     * @return array<string, list<string>>
     *                                     Rules for each query parameter. The methods below read them leniently, as a search page answers anything.
     */
    public function rules(): array
    {
        return [];
    }

    /**
     * The words searched for, with any markup taken out.
     */
    public function words(): string
    {
        return trim(strip_tags((string) $this->query('s', '')));
    }

    /**
     * The person whose speeches to search, or null.
     */
    public function person(): ?int
    {
        $pid = (string) $this->query('pid', '');

        return ctype_digit($pid) ? (int) $pid : null;
    }

    /**
     * The words as the search engine reads them: with the person, and the old section= and groupby= parameters.
     */
    public function searchString(): string
    {
        $parts = [$this->words()];
        if ($this->person() !== null) {
            $parts[] = 'speaker:'.$this->person();
        }
        foreach ($this->filters() as $prefix => $value) {
            $parts[] = "$prefix:$value";
        }

        return trim(implode(' ', array_filter($parts)));
    }

    /**
     * Whether the search is for one person's speeches, chosen with ?pid= or with speaker: among the words.
     */
    public function forOneSpeaker(): bool
    {
        preg_match_all('/(?<!\S)speaker:(\d+)/', $this->searchString(), $matches);

        return count(array_unique($matches[1])) === 1;
    }

    /**
     * The path of this search's RSS feed, for the search string and any houses chosen.
     */
    public function feedPath(): string
    {
        return 'search/rss/?'.http_build_query(array_filter(['s' => $this->searchString(), 'in' => $this->chosen()]));
    }

    /**
     * The old section= (or maj=) and groupby= parameters, for the forms to carry along.
     *
     * @return array<string, string>
     *                               The valid ones, keyed section and groupby.
     */
    public function filters(): array
    {
        $filters = [
            'section' => (string) ($this->query('section') ?: $this->query('maj', '')),
            'groupby' => (string) $this->query('groupby', ''),
        ];

        return array_filter($filters, fn (string $value): bool => preg_match('/^[a-z0-9]+$/i', $value) === 1);
    }

    /**
     * The page of results, from 1.
     */
    public function page(): int
    {
        $page = (string) $this->query('p', '1');

        return ctype_digit($page) && (int) $page > 0 ? (int) $page : 1;
    }

    /**
     * How many results a feed's page has, from ?n=: 20 unless given, and at most 1,000.
     */
    public function perPage(): int
    {
        $n = (string) $this->query('n', '');

        return ctype_digit($n) && (int) $n > 0 ? min((int) $n, 1000) : 20;
    }

    /**
     * How to show the results, from ?o=: "relevance", "person" for who says the words the most, or "date", newest
     * first.
     */
    public function view(): string
    {
        return array_search($this->query('o'), self::ORDERS, true) ?: 'date';
    }

    /**
     * The order of the speeches: "relevance" or "date".
     */
    public function order(): string
    {
        return $this->view() === 'relevance' ? 'relevance' : 'date';
    }

    /**
     * Whether to show who says the words the most.
     */
    public function byPerson(): bool
    {
        return $this->view() === 'person';
    }

    /**
     * The parliament and house keys chosen with ?in[]=, or with old links' ?house=1 or ?house=2.
     *
     * @return list<string>
     *                      The keys, as given.
     */
    public function chosen(): array
    {
        $in = $this->query('in', []);
        $in = array_values(array_filter(is_array($in) ? $in : [$in], 'is_string'));
        $house = match ($this->query('house')) {
            '1' => 'federal-representatives',
            '2' => 'federal-senate',
            default => null,
        };

        return $in === [] && $house !== null ? [$house] : $in;
    }
}
