<?php

namespace OpenAustralia\TWFY\Console;

use Illuminate\Support\Facades\DB;
use OpenAustralia\TWFY\Enums\State;
use OpenAustralia\TWFY\ImportErrors;
use OpenAustralia\TWFY\Parliament\StateChamber;

/**
 * Loads a state's sitting days for a command, and records what went wrong with each for the Import status pages.
 */
trait RecordsImportErrors
{
    /**
     * Loads a day in a transaction. A day that fails is rolled back and reported.
     *
     * @param  \Closure(): array<string, mixed>  $load
     * @return array<string, mixed>|null
     *                                   What the loader returned, or null when the day failed.
     */
    private function loadDay(StateChamber $chamber, string $date, string $label, \Closure $load): ?array
    {
        try {
            $result = DB::transaction($load);
        } catch (\Throwable $e) {
            $this->components->error($label.': '.$e->getMessage());
            $this->recordErrors($chamber->major(), $date, [$e->getMessage()]);

            return null;
        }
        $this->recordErrors($chamber->major(), $date, self::problems($result));

        return $result;
    }

    /**
     * Records a saved day whose details can't be read, when its folder's name gives the house and date.
     */
    private function recordUnreadable(string $directory, \Throwable $error): void
    {
        if (preg_match('{/([a-z]+)_(?:[a-z]+_)*([a-z]+)_debates/(\d{4}-\d{2}-\d{2})$}', $directory, $parts) !== 1) {
            return;
        }
        $chamber = State::tryFrom($parts[1])?->chamber($parts[2]);
        if ($chamber !== null) {
            $this->recordErrors($chamber->major(), $parts[3], [$error->getMessage()]);
        }
    }

    /**
     * What was wrong with a day that did load. The names are in brackets, so Sentry groups the same kind together.
     *
     * @param  array<string, mixed>  $result
     * @return list<string>
     */
    private static function problems(array $result): array
    {
        $names = self::speakers($result['unlisted'] ?? []);
        $unmatched = $result['unmatched'] ?? [];
        $missing = $result['missing'] ?? 0;

        return array_values(array_filter([
            $names === [] ? '' : 'Speakers not in the members files: '.count($names).' ('.implode(', ', $names).')',
            $unmatched === [] ? '' : 'Speakers not matched to a member in the files: '.count($unmatched).' ('.implode(', ', $unmatched).')',
            $missing === 0 ? '' : "Parts of the day that were not saved: $missing",
        ]));
    }

    /**
     * The speakers missing from the members files, each as the state's id with the name the Hansard printed.
     *
     * @param  array<int, string>  $unlisted
     *                                        The names, by the state's id.
     * @return list<string>
     */
    private static function speakers(array $unlisted): array
    {
        return array_map(fn (int $id, string $name): string => "$id $name", array_keys($unlisted), $unlisted);
    }

    /**
     * Replaces the loader's errors for a day. Not being able to record them never stops the load.
     *
     * @param  list<string>  $messages
     */
    private function recordErrors(int $major, string $date, array $messages): void
    {
        try {
            ImportErrors::replace($date, $major, 'loader', $messages);
        } catch (\Throwable $e) {
            $this->components->warn("Could not record the import errors for $date: ".$e->getMessage());
        }
    }
}
