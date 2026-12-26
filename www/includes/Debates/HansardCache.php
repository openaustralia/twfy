<?php

namespace OpenAustralia\TWFY\Debates;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use OpenAustralia\TWFY\Models\Hansard;

/**
 * Keeps what the debates pages work out from the hansard table until the table changes or the day ends.
 *
 * Each key holds one value with the version it was built from, so a load needs no cache clearing: whichever loader
 * writes a row, Perl or PHP, changes the version, and the next page builds the value again in place.
 */
final class HansardCache
{
    /**
     * The value cached under a key, or the one $build makes when the table has changed since it was cached.
     *
     * @param  string  $key
     *                       What the value is, such as "hansard.years.1-101".
     * @param  \Closure  $build
     *                           Works the value out. It should return only arrays, strings, numbers or null, so nothing is unserialised as an
     *                           object.
     */
    public static function remember(string $key, \Closure $build): mixed
    {
        $version = self::version();
        $entry = Cache::get($key);
        if (is_array($entry) && ($entry['version'] ?? null) === $version) {
            return $entry['value'];
        }
        $value = $build();
        Cache::put($key, ['version' => $version, 'value' => $value], Carbon::now()->addDay());

        return $value;
    }

    /**
     * Today, and the newest id and modified time in the hansard table. MySQL reads both from their indexes.
     */
    public static function version(): string
    {
        $latest = Hansard::query()->toBase()->selectRaw('max(epobject_id) as id, max(modified) as modified')->first();

        return Carbon::today()->toDateString().'|'.$latest->id.'|'.$latest->modified;
    }
}
