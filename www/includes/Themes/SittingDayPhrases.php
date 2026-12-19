<?php

namespace OpenAustralia\TWFY\Themes;

use Illuminate\Support\Carbon;
use OpenAustralia\TWFY\Enums\HansardType;
use OpenAustralia\TWFY\Models\Hansard;
use OpenAustralia\TWFY\Models\SittingDayPhrase;

/**
 * The key phrases of a house's sitting days: found with TextRank, saved, and read back with procedural ones pushed down.
 */
final class SittingDayPhrases {

    /**
     * How many of a day's phrases are kept, more than any page shows, so the history knows the common ones.
     */
    public const KEPT = 200;

    public function __construct(
      private readonly PhraseRank $rank = new PhraseRank(),
      private readonly PhraseHistory $history = new PhraseHistory(),
    ) {
    }

    /**
     * The days a house sat between two dates, oldest first.
     *
     * @return list<\Illuminate\Support\Carbon>
     *   The days.
     */
    public function sittingDays(int $major, Carbon $from, Carbon $to): array {
        return Hansard::query()
          ->where('major', $major)
          ->whereBetween('hdate', [$from->toDateString(), $to->toDateString()])
          ->distinct()
          ->orderBy('hdate')
          ->pluck('hdate')
          ->map(fn (mixed $date): Carbon => Carbon::parse($date)->startOfDay())
          ->values()
          ->all();
    }

    /**
     * The first day a house sat, or null when it has no sittings.
     */
    public function firstSittingDay(int $major): ?Carbon {
        $date = Hansard::query()->where('major', $major)->min('hdate');
        return $date === null ? null : Carbon::parse($date)->startOfDay();
    }

    /**
     * Works out the phrases of each sitting day in a range that has none saved yet.
     *
     * @param int $major
     *   The house's hansard.major number.
     * @param \Illuminate\Support\Carbon $from
     *   The first day.
     * @param \Illuminate\Support\Carbon $to
     *   The last day.
     * @param \Closure(\Illuminate\Support\Carbon, int): void|null $saved
     *   Told each day worked out, with how many phrases were saved.
     *
     * @return int
     *   How many days already had phrases.
     */
    public function calculateMissing(int $major, Carbon $from, Carbon $to, ?\Closure $saved = null): int {
        $kept = 0;
        foreach ($this->sittingDays($major, $from, $to) as $day) {
            if ($this->calculated($major, $day)) {
                $kept++;
                continue;
            }
            $count = $this->calculate($major, $day);
            if ($saved !== null) {
                $saved($day, $count);
            }
        }
        return $kept;
    }

    /**
     * Whether a day's phrases have been worked out.
     */
    public function calculated(int $major, Carbon $date): bool {
        return SittingDayPhrase::query()->where('major', $major)->whereDate('hdate', $date->toDateString())->exists();
    }

    /**
     * Works out a day's key phrases from its headings and speeches and saves them, in place of any saved before.
     *
     * @return int
     *   How many phrases were saved.
     */
    public function calculate(int $major, Carbon $date): int {
        $texts = Hansard::onDay($major, $date->toDateString())
          ->whereIn('htype', [HansardType::MajorHeading->value, HansardType::MinorHeading->value, HansardType::Speech->value])
          ->with('epobject:epobject_id,body')
          ->orderBy('hpos')
          ->get()
          ->map(fn (Hansard $item): string => (string) $item->epobject?->body)
          ->all();
        $phrases = $this->rank->rank($texts, self::KEPT);

        $now = Carbon::now();
        $rows = array_map(fn (array $phrase): array => [
            'major' => $major,
            'hdate' => $date->toDateString(),
            'phrase' => mb_substr($phrase['phrase'], 0, 191),
            'label' => mb_substr($phrase['label'], 0, 191),
            'score' => $phrase['score'],
            'occurrences' => $phrase['occurrences'],
            'created_at' => $now,
            'updated_at' => $now,
        ], $phrases);

        SittingDayPhrase::query()->getConnection()->transaction(function () use ($major, $date, $rows): void {
            SittingDayPhrase::query()->where('major', $major)->whereDate('hdate', $date->toDateString())->delete();
            foreach (array_chunk($rows, 100) as $chunk) {
                SittingDayPhrase::query()->insert($chunk);
            }
        });
        return count($rows);
    }

    /**
     * What a day was about: its saved phrases, with ones common over the year before pushed down, best first.
     *
     * @return list<array{label: string, score: float}>
     *   The phrases, each as written, with its weighted score.
     */
    public function top(int $major, Carbon $date, int $limit): array {
        $saved = SittingDayPhrase::query()->where('major', $major)->whereDate('hdate', $date->toDateString())->get();
        $weights = $this->history->weights($major, $date, $saved->pluck('phrase')->all());

        $phrases = $saved
          ->map(fn (SittingDayPhrase $phrase): array => ['label' => $phrase->label, 'score' => $phrase->score * $weights[$phrase->phrase]])
          ->filter(fn (array $phrase): bool => $phrase['score'] > 0)
          ->sortByDesc('score')
          ->values()
          ->all();
        return array_slice(Overlaps::remove($phrases), 0, $limit);
    }

}
