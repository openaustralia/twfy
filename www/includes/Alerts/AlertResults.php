<?php

namespace OpenAustralia\TWFY\Alerts;

use OpenAustralia\TWFY\AlertMaxAge;
use OpenAustralia\TWFY\Enums\House;
use OpenAustralia\TWFY\Models\Gidredirect;

/**
 * What one alert found in each house since the last email.
 */
final class AlertResults
{
    /**
     * How many items an email shows from each house.
     */
    public const SHOWN = 3;

    /**
     * The mailer has never emailed about debates before this date.
     */
    private const EARLIEST = '2008-01-14';

    /**
     * @param  string  $description  What the alert is for, such as "containing the word budget".
     * @param  list<ChamberResults>  $chambers  The houses with something to show, the House of Representatives first.
     */
    private function __construct(
        public readonly int $alertId,
        public readonly string $token,
        public readonly string $criteria,
        public readonly string $description,
        public readonly array $chambers,
    ) {}

    /**
     * Sorts out what a search found, or null when none of it is new.
     *
     * @param  array<string, mixed>  $data  What DEBATELIST::_get_data_by_search() returned.
     * @param  string|null  $today  The date to judge a debate's age against, as YYYY-MM-DD. Null means today.
     */
    public static function fromSearch(int $alertId, string $token, string $criteria, array $data, ?string $today = null): ?self
    {
        $chambers = [];
        foreach (House::cases() as $house) {
            $rows = array_filter($data['rows'] ?? [], fn (array $row): bool => $row['major'] == $house->debatesMajor() && self::isNew($row, $house, $today));
            // Newest day first, then in the order they were said.
            usort($rows, fn (array $a, array $b): int => [$b['hdate'], $a['hpos']] <=> [$a['hdate'], $b['hpos']]);
            if ($rows !== []) {
                $chambers[] = new ChamberResults($house, count($rows), array_slice($rows, 0, self::SHOWN));
            }
        }

        return $chambers === [] ? null : new self($alertId, $token, $criteria, trim(html_entity_decode($data['searchdescription'])), $chambers);
    }

    /**
     * Whether an item is recent, and not an old one that has moved to a new address.
     *
     * @param  array<string, mixed>  $row
     */
    private static function isNew(array $row, House $house, ?string $today): bool
    {
        return $row['hdate'] >= self::EARLIEST
            && AlertMaxAge::isWithinMaxAge($row['hdate'], $today)
            && Gidredirect::where('gid_to', 'uk.org.publicwhip/'.ChamberResults::section($house).'/'.$row['gid'])->doesntExist();
    }
}
