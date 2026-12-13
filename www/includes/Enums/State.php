<?php

namespace OpenAustralia\TWFY\Enums;

use OpenAustralia\TWFY\NswImport\NswChamber;

/**
 * The states and territories of Australia, in the order the State parliaments page lists them.
 */
enum State: string {

    case NewSouthWales = 'nsw';
    case Victoria = 'vic';
    case Queensland = 'qld';
    case WesternAustralia = 'wa';
    case SouthAustralia = 'sa';
    case Tasmania = 'tas';
    case AustralianCapitalTerritory = 'act';
    case NorthernTerritory = 'nt';

    /**
     * The name of the state or territory.
     */
    public function title(): string {
        return match ($this) {
            self::NewSouthWales => 'New South Wales',
            self::Victoria => 'Victoria',
            self::Queensland => 'Queensland',
            self::WesternAustralia => 'Western Australia',
            self::SouthAustralia => 'South Australia',
            self::Tasmania => 'Tasmania',
            self::AustralianCapitalTerritory => 'Australian Capital Territory',
            self::NorthernTerritory => 'Northern Territory',
        };
    }

    /**
     * The names of its parliament's houses, as the parliament itself calls them.
     *
     * Queensland, the ACT and the Northern Territory each have one house.
     *
     * @return list<string>
     *   The houses, the lower house first.
     */
    public function houses(): array {
        return match ($this) {
            self::NewSouthWales => array_map(fn (NswChamber $chamber): string => $chamber->apiName(), NswChamber::cases()),
            self::Victoria, self::WesternAustralia => ['Legislative Assembly', 'Legislative Council'],
            self::SouthAustralia, self::Tasmania => ['House of Assembly', 'Legislative Council'],
            self::Queensland, self::AustralianCapitalTerritory, self::NorthernTerritory => ['Legislative Assembly'],
        };
    }

    /**
     * Whether any of its debates are loaded, which for now is only New South Wales.
     */
    public function isLoaded(): bool {
        return $this === self::NewSouthWales;
    }

}
