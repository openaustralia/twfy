<?php

namespace OpenAustralia\TWFY\Themes;

use Illuminate\Support\Carbon;
use OpenAustralia\TWFY\Models\DebateTheme;
use OpenAustralia\TWFY\Models\SittingDayPhrase;

/**
 * The themes of a house's month: the key phrases of its sitting days that stood out most against the year before.
 */
final class MonthlyThemes {

    /**
     * How many themes a month has.
     */
    public const COUNT = 10;

    public function __construct(
      private readonly PhraseHistory $history = new PhraseHistory(),
      private readonly ThemeGroups $groups = new ThemeGroups(),
    ) {
    }

    /**
     * Works out a month's themes from its saved sitting day phrases and saves them, in place of any saved before.
     *
     * @param int $major
     *   The house's hansard.major number.
     * @param \Illuminate\Support\Carbon $month
     *   Any day in the month.
     *
     * @return list<\OpenAustralia\TWFY\Models\DebateTheme>
     *   The themes, best first.
     */
    public function calculate(int $major, Carbon $month): array {
        $start = $month->copy()->startOfMonth();
        $themes = $this->find($major, $start);

        $now = Carbon::now();
        $rows = [];
        foreach ($themes as $i => $theme) {
            $rows[] = [
                'major' => $major,
                'month' => $start->toDateString(),
                'rank' => $i + 1,
                'phrase' => $theme['phrase'],
                'label' => $theme['label'],
                'score' => $theme['score'],
                'sitting_days' => $theme['sitting_days'],
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        DebateTheme::query()->getConnection()->transaction(function () use ($major, $start, $rows): void {
            DebateTheme::query()->where('major', $major)->whereDate('month', $start->toDateString())->delete();
            DebateTheme::query()->insert($rows);
        });

        return DebateTheme::query()->where('major', $major)->whereDate('month', $start->toDateString())->orderBy('rank')->get()->all();
    }

    /**
     * The month's themes, best first.
     *
     * A phrase scores its TextRank scores added up over the month, times how unusual it was in the year before. It
     * has to be a key phrase of at least two sitting days, or of the only one.
     *
     * @return list<array{phrase: string, label: string, score: float, sitting_days: int}>
     *   The themes.
     */
    private function find(int $major, Carbon $start): array {
        $rows = SittingDayPhrase::query()
          ->where('major', $major)
          ->where('hdate', '>=', $start->toDateString())
          ->where('hdate', '<', $start->copy()->addMonth()->toDateString())
          ->get();
        if ($rows->isEmpty()) {
            return [];
        }
        $days = $rows->pluck('hdate')->map(fn (Carbon $date): string => $date->toDateString())->unique()->count();

        $phrases = [];
        foreach ($rows as $row) {
            $phrase = $phrases[$row->phrase] ?? ['phrase' => $row->phrase, 'label' => $row->label, 'best' => 0.0, 'score' => 0.0, 'days' => []];
            $phrase['score'] += $row->score;
            $phrase['days'][$row->hdate->toDateString()] = true;
            if ($row->score > $phrase['best']) {
                $phrase['best'] = $row->score;
                $phrase['label'] = $row->label;
            }
            $phrases[$row->phrase] = $phrase;
        }

        $weights = $this->history->weights($major, $start, array_keys($phrases));
        $themes = [];
        foreach ($phrases as $key => $phrase) {
            $score = $phrase['score'] * $weights[$key];
            if (count($phrase['days']) >= min(2, $days) && $score > 0) {
                $themes[] = ['phrase' => (string) $key, 'label' => $phrase['label'], 'score' => $score, 'days' => array_map('strval', array_keys($phrase['days']))];
            }
        }
        usort($themes, fn (array $a, array $b): int => [$b['score'], $a['phrase']] <=> [$a['score'], $b['phrase']]);

        $found = array_map(
            fn (array $group): array => ['phrase' => $group['phrase'], 'label' => $group['label'], 'score' => $group['score'], 'sitting_days' => count($group['days'])],
            Overlaps::remove($this->groups->group($major, $start, $themes)),
        );
        return array_slice($found, 0, self::COUNT);
    }

}
