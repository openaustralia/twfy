<?php

namespace OpenAustralia\TWFY\Themes;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use OpenAustralia\TWFY\Models\SittingDayPhrase;

/**
 * How unusual a phrase is for a house, from the sitting days it was a key phrase of in the year before.
 *
 * A phrase that is a key phrase of nearly every sitting day, such as "second reading" or "Prime Minister", says
 * nothing about what a day or month was about, so it weighs close to nothing. One that was rarely or never a key
 * phrase weighs most. This is the inverse document frequency of tf-idf, with sitting days as the documents.
 */
final class PhraseHistory {

    /**
     * How far back the history reaches.
     */
    public const MONTHS = 12;

    /**
     * The weight of each phrase, against the house's sitting days in the twelve months before a day.
     *
     * @param int $major
     *   The house's hansard.major number.
     * @param \Illuminate\Support\Carbon $before
     *   The day the history ends before.
     * @param list<string> $phrases
     *   The phrases, in lower case.
     *
     * @return array<string, float>
     *   Each phrase's weight, from 0 for a phrase of every day. Every phrase weighs 1 when there is no history yet.
     */
    public function weights(int $major, Carbon $before, array $phrases): array {
        $window = $this->window($major, $before);
        $days = (clone $window)->distinct()->count('hdate');
        if ($days === 0) {
            return array_fill_keys($phrases, 1.0);
        }

        $counts = [];
        foreach (array_chunk($phrases, 500) as $chunk) {
            $rows = (clone $window)
              ->whereIn('phrase', $chunk)
              ->groupBy('phrase')
              ->selectRaw('phrase, COUNT(DISTINCT hdate) AS days')
              ->toBase()
              ->get();
            foreach ($rows as $row) {
                $counts[mb_strtolower($row->phrase)] = (int) $row->days;
            }
        }

        $weights = [];
        foreach ($phrases as $phrase) {
            $weights[$phrase] = log(($days + 1) / (($counts[$phrase] ?? 0) + 1));
        }
        return $weights;
    }

    /**
     * How unusual each word is for a house, from the sitting days in the year before that a key phrase held it.
     *
     * @param int $major
     *   The house's hansard.major number.
     * @param \Illuminate\Support\Carbon $before
     *   The day the history ends before.
     * @param list<string> $stems
     *   The words, as PhraseWords::stems() gives them.
     *
     * @return array<string, float>
     *   Each word's weight, from 0 for a word in a key phrase of every day. Every word weighs 1 when there is no history yet.
     */
    public function wordWeights(int $major, Carbon $before, array $stems): array {
        $window = $this->window($major, $before);
        $days = (clone $window)->distinct()->count('hdate');
        if ($days === 0 || $stems === []) {
            return array_fill_keys($stems, 1.0);
        }

        $rows = (clone $window)
          ->where(function ($query) use ($stems): void {
              foreach ($stems as $stem) {
                  $query->orWhere('phrase', 'like', '%' . mb_substr($stem, 0, max(3, mb_strlen($stem) - 1)) . '%');
              }
          })
          ->distinct()
          ->select('hdate', 'phrase')
          ->toBase()
          ->get();
        $seen = [];
        foreach ($rows as $row) {
            foreach (PhraseWords::stems($row->phrase) as $stem) {
                $seen[$stem][$row->hdate] = true;
            }
        }

        $weights = [];
        foreach ($stems as $stem) {
            $weights[$stem] = log(($days + 1) / (count($seen[$stem] ?? []) + 1));
        }
        return $weights;
    }

    /**
     * The house's saved phrases from the twelve months before a day.
     *
     * @return \Illuminate\Database\Eloquent\Builder<\OpenAustralia\TWFY\Models\SittingDayPhrase>
     *   The query.
     */
    private function window(int $major, Carbon $before): Builder {
        return SittingDayPhrase::query()
          ->where('major', $major)
          ->where('hdate', '>=', $before->copy()->subMonths(self::MONTHS)->toDateString())
          ->where('hdate', '<', $before->toDateString());
    }

}
