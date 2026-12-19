<?php

namespace OpenAustralia\TWFY\Themes;

/**
 * Finds the key phrases in some text with TextRank (Mihalcea and Tarau, 2004), without any trained model.
 *
 * The text is cut into candidate phrases at stopwords, numbers and punctuation, so "the cost of living crisis" gives
 * "cost of living crisis". The words left are joined into a graph, each word linked to its neighbours, and ranked
 * with PageRank. A phrase scores the sum of its words' ranks, so a phrase made of well-connected words comes first,
 * times the log of how often it was said, so a phrase said often beats one said twice.
 * Each run of words inside a candidate counts as a phrase too, so "Fair Work Act review" also counts "Fair Work Act".
 */
final class PhraseRank {

    /**
     * The longest phrase, in words, counting the joining words inside it.
     */
    private const MAX_WORDS = 5;

    /**
     * Words that may join two others inside a phrase, as "of" does in "cost of living", but never start or end one.
     */
    private const JOINERS = ['of', 'for', 'and'];

    /**
     * How far, in words, a word's neighbours reach.
     */
    private const WINDOW = 2;

    /**
     * PageRank's damping factor.
     */
    private const DAMPING = 0.85;

    /**
     * Rounds of PageRank, which settles well before this on a day's text.
     */
    private const ITERATIONS = 30;

    /**
     * Words that never stand in a phrase: common English, and words every debate uses.
     */
    private const STOPWORDS = [
        'a', 'about', 'above', 'across', 'actually', 'after', 'again', 'against', 'ago', 'all', 'almost', 'already',
        'also', 'although', 'always', 'am', 'among', 'an', 'and', 'another', 'any', 'anyone', 'anything', 'are',
        'around', 'as', 'ask', 'asked', 'at', 'away', 'back', 'be', 'because', 'been', 'before', 'being', 'believe',
        'below', 'best', 'better', 'between', 'both', 'bring', 'but', 'by', 'can', 'cannot', 'certainly', 'clear',
        'clearly', 'come', 'comes', 'could', 'day', 'days', 'did', 'do', 'does', 'doing', 'done', 'down', 'during',
        'each', 'either', 'else', 'end', 'enough', 'even', 'ever', 'every', 'example', 'fact', 'far', 'few', 'first',
        'for', 'from', 'further', 'get', 'gets', 'getting', 'give', 'given', 'go', 'goes', 'going', 'good', 'got',
        'great', 'had', 'has', 'have', 'having', 'he', 'her', 'here', 'hers', 'herself', 'him', 'himself', 'his',
        'how', 'however', 'i', 'if', 'important', 'in', 'indeed', 'into', 'is', 'issue', 'issues', 'it', 'its',
        'itself', 'just', 'keep', 'know', 'last', 'later', 'least', 'less', 'let', 'like', 'look', 'lot', 'lots',
        'made', 'make', 'makes', 'making', 'many', 'matter', 'may', 'me', 'mean', 'means', 'might', 'more', 'most',
        'much', 'must', 'my', 'myself', 'need', 'needs', 'never', 'new', 'next', 'no', 'nor', 'not', 'nothing', 'now',
        'of', 'off', 'often', 'on', 'once', 'one', 'only', 'or', 'other', 'others', 'our', 'ours', 'ourselves', 'out',
        'over', 'own', 'part', 'particular', 'particularly', 'people', 'place', 'point', 'put', 'quite', 'rather',
        'really', 'right', 'said', 'same', 'say', 'saying', 'says', 'see', 'seen', 'she', 'should', 'since', 'so',
        'some', 'something', 'still', 'such', 'sure', 'take', 'taken', 'taking', 'tell', 'than', 'thank', 'thanks',
        'that', 'the', 'their', 'theirs', 'them', 'themselves', 'then', 'there', 'these', 'they', 'thing', 'things',
        'think', 'this', 'those', 'though', 'through', 'time', 'times', 'to', 'today', 'together', 'too', 'under',
        'until', 'up', 'upon', 'us', 'use', 'used', 'very', 'want', 'wants', 'was', 'way', 'ways', 'we', 'week',
        'well', 'went', 'were', 'what', 'whatever', 'when', 'where', 'whether', 'which', 'while', 'who', 'whole',
        'whom', 'whose', 'why', 'will', 'with', 'within', 'without', 'would', 'year', 'years', 'yes', 'yet',
        'you', 'your', 'yours', 'yourself',
        // Words of the chamber itself, which say nothing about what a day was about.
        'agree', 'agreed', 'amendment', 'amendments', 'bill', 'bills', 'chair', 'clause', 'colleague', 'colleagues',
        'debate', 'deputy', 'division', 'gentleman', 'hon', 'honourable', 'house', 'leave', 'member', 'members',
        'motion', 'move', 'moved', 'mr', 'mrs', 'ms', 'order', 'orders', 'parliament', 'president', 'question',
        'questions', 'read', 'reading', 'second', 'seek', 'senate', 'senator', 'senators', 'speaker', 'speech',
        'standing', 'third',
    ];

    /**
     * The stopwords, as keys, for quick lookup.
     *
     * @var array<string, true>
     */
    private array $stopwords;

    public function __construct() {
        $this->stopwords = self::stopwords();
    }

    /**
     * The stopwords, as keys, for quick lookup.
     *
     * @return array<string, true>
     *   The stopwords.
     */
    public static function stopwords(): array {
        return array_fill_keys(self::STOPWORDS, true);
    }

    /**
     * The key phrases in the texts, best first.
     *
     * @param list<string> $texts
     *   The texts, such as a day's speeches. They may hold HTML, which is ignored.
     * @param int $limit
     *   The most phrases to return.
     *
     * @return list<array{phrase: string, label: string, score: float, occurrences: int}>
     *   Each phrase in lower case, as it was most often written, its score, and how many times it appears.
     */
    public function rank(array $texts, int $limit): array {
        $candidates = [];
        foreach ($texts as $text) {
            foreach ($this->candidates($text) as $candidate) {
                $candidates[] = $candidate;
            }
        }
        $ranks = $this->wordRanks($candidates);

        $phrases = [];
        foreach ($candidates as $candidate) {
            foreach ($this->parts($candidate) as $words) {
                $this->count($phrases, $words, $ranks);
            }
        }

        $results = [];
        foreach ($phrases as $phrase => $found) {
            // A phrase said once is a turn of speech, not something the day was about.
            if ($found['occurrences'] < 2) {
                continue;
            }
            arsort($found['labels']);
            $results[] = [
                'phrase' => (string) $phrase,
                'label' => (string) array_key_first($found['labels']),
                'score' => $found['score'] * log(1 + $found['occurrences'], 2),
                'occurrences' => $found['occurrences'],
            ];
        }
        usort($results, fn (array $a, array $b): int => [$b['score'], $b['occurrences'], $a['phrase']] <=> [$a['score'], $a['occurrences'], $b['phrase']]);
        return array_slice($results, 0, $limit);
    }

    /**
     * Counts one use of a phrase, and the way it was written.
     *
     * @param array<string, array{score: float, occurrences: int, labels: array<string, int>}> $phrases
     *   The phrases so far, by the phrase in lower case.
     * @param list<string> $words
     *   The phrase's words, as written.
     * @param array<string, float> $ranks
     *   Each word's rank.
     */
    private function count(array &$phrases, array $words, array $ranks): void {
        $key = mb_strtolower(implode(' ', $words));
        if (!isset($phrases[$key])) {
            $phrases[$key] = ['score' => 0.0, 'occurrences' => 0, 'labels' => []];
            foreach ($words as $word) {
                $phrases[$key]['score'] += $ranks[mb_strtolower($word)] ?? 0.0;
            }
        }
        $phrases[$key]['occurrences']++;
        $label = implode(' ', $words);
        $phrases[$key]['labels'][$label] = ($phrases[$key]['labels'][$label] ?? 0) + 1;
    }

    /**
     * A candidate and every run of words inside it, so "Fair Work Act" counts when "Fair Work Act review" is said.
     *
     * A run never starts or ends with a joining word.
     *
     * @param list<string> $words
     *   The candidate's words.
     *
     * @return list<list<string>>
     *   The runs, each once.
     */
    private function parts(array $words): array {
        $parts = [];
        $count = count($words);
        for ($start = 0; $start < $count; $start++) {
            if (in_array(mb_strtolower($words[$start]), self::JOINERS, true)) {
                continue;
            }
            for ($length = $count - $start; $length > 0; $length--) {
                if (!in_array(mb_strtolower($words[$start + $length - 1]), self::JOINERS, true)) {
                    $parts[] = array_slice($words, $start, $length);
                }
            }
        }
        return $parts;
    }

    /**
     * The candidate phrases in a text, in order, each as its words as written.
     *
     * @return list<list<string>>
     *   The phrases.
     */
    public function candidates(string $text): array {
        $text = html_entity_decode(strip_tags(str_replace('<', ' <', $text)), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        // Words, kept with inner apostrophes and hyphens ("Commonwealth's", "cost-of-living"); everything else breaks.
        preg_match_all("/[\p{L}][\p{L}'’\-]*[\p{L}]|[\p{L}]|[^\p{L}\s]+/u", $text, $tokens);

        $phrases = [];
        $current = [];
        foreach ($tokens[0] as $token) {
            $word = rtrim(str_replace('’', "'", $token), "'");
            $lower = mb_strtolower($word);
            $isWord = preg_match('/^\p{L}/u', $word) === 1;
            if ($isWord && in_array($lower, self::JOINERS, true) && $current !== [] && count($current) < self::MAX_WORDS - 1) {
                $current[] = $word;
                continue;
            }
            if ($isWord && !isset($this->stopwords[$lower]) && mb_strlen($lower) > 1 && count($current) < self::MAX_WORDS) {
                $current[] = $word;
                continue;
            }
            $this->keep($phrases, $current);
            $current = [];
            if ($isWord && !isset($this->stopwords[$lower]) && mb_strlen($lower) > 1) {
                $current[] = $word;
            }
        }
        $this->keep($phrases, $current);
        return $phrases;
    }

    /**
     * Adds a phrase to the list, without any joining words left at its end.
     *
     * @param list<list<string>> $phrases
     *   The phrases so far.
     * @param list<string> $words
     *   The phrase's words.
     */
    private function keep(array &$phrases, array $words): void {
        while ($words !== [] && in_array(mb_strtolower(end($words)), self::JOINERS, true)) {
            array_pop($words);
        }
        if ($words !== []) {
            $phrases[] = $words;
        }
    }

    /**
     * Each word's PageRank, with words linked to the words near them in the phrases.
     *
     * Joining words are left out of the graph, so "cost of living" links "cost" and "living".
     *
     * @param list<list<string>> $phrases
     *   The phrases, in order.
     *
     * @return array<string, float>
     *   Each word's rank, by the word in lower case.
     */
    private function wordRanks(array $phrases): array {
        $links = [];
        foreach ($phrases as $words) {
            $content = array_values(array_filter(array_map('mb_strtolower', $words), fn (string $word): bool => !in_array($word, self::JOINERS, true)));
            foreach ($content as $i => $word) {
                $links[$word] ??= [];
                for ($j = $i + 1; $j < min(count($content), $i + self::WINDOW + 1); $j++) {
                    if ($content[$j] !== $word) {
                        $links[$word][$content[$j]] = ($links[$word][$content[$j]] ?? 0) + 1;
                        $links[$content[$j]][$word] = ($links[$content[$j]][$word] ?? 0) + 1;
                    }
                }
            }
        }
        if ($links === []) {
            return [];
        }

        $weights = array_map('array_sum', $links);
        $ranks = array_fill_keys(array_keys($links), 1.0);
        for ($round = 0; $round < self::ITERATIONS; $round++) {
            $next = [];
            foreach ($links as $word => $neighbours) {
                $sum = 0.0;
                foreach ($neighbours as $neighbour => $weight) {
                    $sum += $weight / $weights[$neighbour] * $ranks[$neighbour];
                }
                $next[$word] = (1 - self::DAMPING) + self::DAMPING * $sum;
            }
            $ranks = $next;
        }
        return $ranks;
    }

}
