<?php

namespace OpenAustralia\TWFY\Alerts;

use OpenAustralia\TWFY\Enums\House;

/**
 * What one alert found in one house.
 */
final class ChamberResults
{
    /**
     * @param  int  $total  How many items the alert found, including those not shown.
     * @param  list<array<string, mixed>>  $shown  The first few, as DEBATELIST::_get_data_by_search() gives them.
     */
    public function __construct(
        public readonly House $house,
        public readonly int $total,
        public readonly array $shown,
    ) {}

    /**
     * The house's name in the search page's "section:" filter.
     */
    public static function section(House $house): string
    {
        return match ($house) {
            House::Representatives => 'debate',
            House::Senate => 'senate',
        };
    }

    public function hasMore(): bool
    {
        return $this->total > count($this->shown);
    }
}
