<?php

namespace OpenAustralia\TWFY\Account;

use OpenAustralia\TWFY\Models\ApiStat;

/**
 * How many calls some API keys have made, as the account page shows them.
 */
class ApiKeyUsage {

    /**
     * The calls each key made in the last day, week and month, and in all, by the database clock.
     *
     * One query for all the keys, answered from the api_stats (api_key, query_time) index.
     *
     * @param list<string> $keys
     *   The keys.
     *
     * @return array<string, array{day: int, week: int, month: int, total: int}>
     *   The counts for each key, zero for a key never used. Calls made with the key in other capitals, which the API
     *   accepts, count too.
     */
    public static function for(array $keys): array {
        $zero = ['day' => 0, 'week' => 0, 'month' => 0, 'total' => 0];
        $usage = array_fill_keys($keys, $zero);
        if ($keys === []) {
            return $usage;
        }

        $rows = ApiStat::whereIn('api_key', $keys)
          ->select('api_key')
          ->selectRaw('SUM(query_time > NOW() - INTERVAL 1 DAY) AS day')
          ->selectRaw('SUM(query_time > NOW() - INTERVAL 1 WEEK) AS week')
          ->selectRaw('SUM(query_time > NOW() - INTERVAL 1 MONTH) AS month')
          ->selectRaw('COUNT(*) AS total')
          ->groupBy('api_key')
          ->get();

        $requested = array_combine(array_map('strtolower', $keys), $keys);
        foreach ($rows as $row) {
            $usage[$requested[strtolower($row->api_key)]] = [
                'day' => (int) $row->day,
                'week' => (int) $row->week,
                'month' => (int) $row->month,
                'total' => (int) $row->total,
            ];
        }

        return $usage;
    }

}
