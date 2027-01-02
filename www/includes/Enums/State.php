<?php

namespace OpenAustralia\TWFY\Enums;

use OpenAustralia\TWFY\ActImport\ActChamber;
use OpenAustralia\TWFY\NswImport\NswChamber;
use OpenAustralia\TWFY\NtImport\NtChamber;
use OpenAustralia\TWFY\Parliament\StateChamber;
use OpenAustralia\TWFY\SaImport\SaChamber;
use OpenAustralia\TWFY\TasImport\TasChamber;
use OpenAustralia\TWFY\VicImport\VicChamber;
use OpenAustralia\TWFY\WaImport\WaChamber;

/**
 * The states and territories of Australia, in the order the State parliaments page lists them.
 */
enum State: string
{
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
    public function title(): string
    {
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
     * The word for its chambers, such as "Western Australian" in "Western Australian Legislative Assembly".
     */
    public function adjective(): string
    {
        return match ($this) {
            self::Victoria => 'Victorian',
            self::WesternAustralia => 'Western Australian',
            self::SouthAustralia => 'South Australian',
            self::Tasmania => 'Tasmanian',
            self::AustralianCapitalTerritory => 'ACT',
            default => $this->title(),
        };
    }

    /**
     * The names of its parliament's houses, as the parliament itself calls them.
     *
     * Queensland, the ACT and the Northern Territory each have one house.
     *
     * @return list<string>
     *                      The houses, the lower house first.
     */
    public function houses(): array
    {
        return match ($this) {
            self::NewSouthWales, self::Victoria, self::WesternAustralia, self::SouthAustralia, self::Tasmania => array_map(fn (StateChamber $chamber): string => $chamber->apiName(), $this->chambers()),
            self::Queensland, self::AustralianCapitalTerritory, self::NorthernTerritory => ['Legislative Assembly'],
        };
    }

    /**
     * Whether its members are loaded.
     */
    public function isLoaded(): bool
    {
        return $this->chambers() !== [];
    }

    /**
     * Whether its debates are loaded as well as its members.
     */
    public function hasDebates(): bool
    {
        return $this->isLoaded() && $this !== self::Tasmania;
    }

    /**
     * Whether it is a territory rather than a state.
     */
    public function isTerritory(): bool
    {
        return $this === self::AustralianCapitalTerritory || $this === self::NorthernTerritory;
    }

    /**
     * What to say beside its name about what isn't here, or null when nothing is missing.
     */
    public function note(): ?string
    {
        return match ($this) {
            self::Queensland => 'Not added yet',
            self::Tasmania => 'Members only. We can\'t add its debates yet.',
            self::NorthernTerritory => 'We add its debates by hand, so new ones can take a while.',
            default => null,
        };
    }

    /**
     * Why its debates can't be added, for a member's profile, or null when nothing stops them.
     */
    public function noDebatesReason(): ?string
    {
        return match ($this) {
            self::Tasmania => 'The Parliament of Tasmania blocks the public from automated archiving of its Hansard records.',
            default => null,
        };
    }

    /**
     * Why its debates are loaded by hand rather than fetched each day, or null when they are fetched.
     */
    public function manualReason(): ?string
    {
        return match ($this) {
            self::NorthernTerritory => 'We add these debates by hand. The Legislative Assembly publishes its Hansard as PDF files on Territory Stories, a library site that asks automated tools not to search it. The Assembly doesn\'t give its members profile pages or ID numbers, so we match each speaker by name. New sitting days can take a while to appear here.',
            default => null,
        };
    }

    /**
     * The chambers whose members or debates are loaded, the lower house first.
     *
     * @return list<StateChamber>
     *                            The chambers, or none for a parliament not loaded yet.
     */
    public function chambers(): array
    {
        return match ($this) {
            self::AustralianCapitalTerritory => ActChamber::cases(),
            self::NewSouthWales => NswChamber::cases(),
            self::Victoria => VicChamber::cases(),
            self::WesternAustralia => WaChamber::cases(),
            self::SouthAustralia => SaChamber::cases(),
            self::NorthernTerritory => NtChamber::cases(),
            self::Tasmania => TasChamber::cases(),
            default => [],
        };
    }

    /**
     * The loaded chamber an address names, such as "assembly", or null when there is none.
     */
    public function chamber(string $slug): ?StateChamber
    {
        return collect($this->chambers())->first(fn (StateChamber $chamber): bool => $chamber->slug() === $slug);
    }

    /**
     * The loaded chamber whose debates are stored under a hansard.major number, in any state, or null for none.
     */
    public static function chamberForMajor(int $major): ?StateChamber
    {
        foreach (self::cases() as $state) {
            foreach ($state->chambers() as $chamber) {
                if ($chamber->major() === $major) {
                    return $chamber;
                }
            }
        }

        return null;
    }

    /**
     * What the start of its parliament's member_ids and person_ids is, for a parliament that is loaded.
     *
     * Each state's ids sit in their own range of a million, far above the federal ones, so they never collide.
     */
    public function idOffset(): int
    {
        return match ($this) {
            self::AustralianCapitalTerritory => 10000000,
            self::NewSouthWales => 3000000,
            self::Victoria => 4000000,
            self::WesternAustralia => 8000000,
            self::SouthAustralia => 5000000,
            self::NorthernTerritory => 6000000,
            self::Tasmania => 9000000,
            default => throw new \LogicException("{$this->title()} has no members loaded"),
        };
    }

    /**
     * The state as the parser's person-links.csv names it, such as "NSW".
     */
    public function abbreviation(): string
    {
        return strtoupper($this->value);
    }

    /**
     * What people call it for short, such as "NSW" or "Vic".
     */
    public function shortName(): string
    {
        return match ($this) {
            self::Victoria, self::Queensland, self::Tasmania => ucfirst($this->value),
            default => $this->abbreviation(),
        };
    }

    /**
     * The time zone its Hansard times are in.
     */
    public function timeZone(): string
    {
        return match ($this) {
            self::NewSouthWales, self::AustralianCapitalTerritory => 'Australia/Sydney',
            self::Victoria => 'Australia/Melbourne',
            self::Queensland => 'Australia/Brisbane',
            self::WesternAustralia => 'Australia/Perth',
            self::SouthAustralia => 'Australia/Adelaide',
            self::Tasmania => 'Australia/Hobart',
            self::NorthernTerritory => 'Australia/Darwin',
        };
    }

    /**
     * The address of the state's flag.
     */
    public function flagUrl(): string
    {
        return '/images/flags/au-'.$this->value.'.svg';
    }

    /**
     * What its parliament calls itself, for a link to its website.
     */
    public function parliamentName(): string
    {
        return match ($this) {
            self::AustralianCapitalTerritory => 'ACT Legislative Assembly',
            self::NewSouthWales => 'NSW Parliament',
            self::Victoria => 'Parliament of Victoria',
            self::WesternAustralia => 'Parliament of Western Australia',
            self::SouthAustralia => 'Parliament of South Australia',
            self::NorthernTerritory => 'Legislative Assembly of the Northern Territory',
            self::Tasmania => 'Parliament of Tasmania',
            default => $this->title().' Parliament',
        };
    }

    /**
     * The address of a member's page on the parliament's website, which numbers members as its Hansard does.
     */
    public function parliamentUrl(int $stateId): ?string
    {
        // These early WA officeholders have local IDs without a Biographical Register page.
        if ($this === self::WesternAustralia && $stateId >= 900010 && $stateId <= 900450) {
            return null;
        }

        return match ($this) {
            self::NewSouthWales => 'https://www.parliament.nsw.gov.au/members/Pages/member-details.aspx?pk='.$stateId,
            // The site answers a member's number by sending them on to their page.
            self::Victoria => 'https://www.parliament.vic.gov.au/members/'.$stateId,
            self::WesternAustralia => 'https://www.parliament.wa.gov.au/parliament/library/mphistoricaldata.nsf/viewMemberFMID/'.$stateId.'?OpenDocument',
            self::SouthAustralia => 'https://www.parliament.sa.gov.au/Search/Member?type=member&id='.$stateId,
            default => null,
        };
    }
}
