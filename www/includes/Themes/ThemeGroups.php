<?php

namespace OpenAustralia\TWFY\Themes;

use Illuminate\Support\Carbon;

/**
 * Joins a month's phrases about the same thing, so "gas supply" and "gas market" take one place, not two.
 *
 * The best phrase starts a group and takes every phrase after it that shares one of its words. Phrases don't join
 * through each other, so a group can't drift from "gas market" through "market" to "stock market". A word only
 * joins phrases if it was uncommon in the year before: "government" and "Australia" tie nothing together.
 */
final class ThemeGroups {

    /**
     * The least weight a word needs to join phrases: it was in a key phrase of fewer than about 1 in 3 sitting days.
     */
    public const LINK_WEIGHT = 1.0;

    public function __construct(
      private readonly PhraseHistory $history = new PhraseHistory(),
    ) {
    }

    /**
     * The phrases in groups, best first.
     *
     * @param int $major
     *   The house's hansard.major number.
     * @param \Illuminate\Support\Carbon $start
     *   The first day of the month.
     * @param list<array{phrase: string, label: string, score: float, days: list<string>}> $themes
     *   The phrases, best first, each with the sitting days it was a key phrase of.
     *
     * @return list<array{phrase: string, label: string, score: float, days: list<string>, joined: list<string>}>
     *   The groups, best first. Each takes its first phrase, adds up the scores, and lists the labels it joined.
     */
    public function group(int $major, Carbon $start, array $themes): array {
        $stems = array_map(fn (array $theme): array => PhraseWords::stems($theme['label']), $themes);
        $weights = $this->history->wordWeights($major, $start, $this->shared($stems));
        $links = array_map(
            fn (array $words): array => array_values(array_filter($words, fn (string $word): bool => ($weights[$word] ?? 0.0) >= self::LINK_WEIGHT)),
            $stems,
        );

        $left = array_keys($themes);
        $groups = [];
        while ($left !== []) {
            $first = array_shift($left);
            $group = $themes[$first] + ['joined' => []];
            $days = array_fill_keys($group['days'], true);
            foreach ($left as $at => $other) {
                if (array_intersect($links[$first], $links[$other]) === []) {
                    continue;
                }
                unset($left[$at]);
                $group['score'] += $themes[$other]['score'];
                $group['joined'][] = $themes[$other]['label'];
                $days += array_fill_keys($themes[$other]['days'], true);
            }
            $group['days'] = array_map('strval', array_keys($days));
            $groups[] = $group;
        }
        usort($groups, fn (array $a, array $b): int => [$b['score'], $a['phrase']] <=> [$a['score'], $b['phrase']]);
        return $groups;
    }

    /**
     * The words that more than one phrase holds, the only ones that can join phrases.
     *
     * @param list<list<string>> $stems
     *   The words of each phrase.
     *
     * @return list<string>
     *   The words.
     */
    private function shared(array $stems): array {
        $counts = array_count_values(array_merge(...$stems ?: [[]]));
        return array_map('strval', array_keys(array_filter($counts, fn (int $count): bool => $count > 1)));
    }

}
