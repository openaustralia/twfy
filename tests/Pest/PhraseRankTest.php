<?php

/**
 * @file
 * TextRank key phrases, from made-up debate text.
 */

require_once __DIR__ . '/../../vendor/autoload.php';

use OpenAustralia\TWFY\Themes\Overlaps;
use OpenAustralia\TWFY\Themes\PhraseRank;

const PHRASE_RANK_SPEECHES = [
    '<p>Mr Speaker, the cost of living is hurting families. The cost of living crisis means interest rates matter.</p>',
    '<p>I move that the bill be now read a second time. Families face the cost of living and higher interest rates.</p>',
    '<p>The National Anti-Corruption Commission has reported. Interest rates are the cost of living issue.</p>',
    '<p>The National Anti-Corruption Commission must be heard.</p>',
];

describe('PhraseRank::candidates()', function () {
    beforeEach(function () {
        $this->candidates = fn (string $text): array => array_map(fn (array $words): string => implode(' ', $words), (new PhraseRank())->candidates($text));
    });

    it('keeps "of" inside a phrase', function () {
        expect(($this->candidates)('The cost of living is high.'))->toContain('cost of living');
    });

    it('splits at stopwords', function () {
        expect(($this->candidates)('Housing affordability and the Reserve Bank.'))->toBe(['Housing affordability', 'Reserve Bank']);
    });

    it('drops a joining word at the end', function () {
        expect(($this->candidates)('A review of.'))->toBe(['review']);
    });

    it('ignores HTML', function () {
        expect(($this->candidates)('<p class="speech">Water<b>security</b></p>'))->toBe(['Water security']);
    });

    it('drops procedural words', function (string $text) {
        expect(($this->candidates)($text))->toBe([]);
    })->with([
        'second reading' => 'That the bill be now read a second time.',
        'speaker' => 'Mr Deputy Speaker, I seek leave.',
    ]);

    it('keeps hyphenated words whole', function () {
        expect(($this->candidates)('The anti-corruption body.'))->toBe(['anti-corruption body']);
    });
});

describe('PhraseRank::rank()', function () {
    beforeEach(function () {
        $this->ranked = (new PhraseRank())->rank(PHRASE_RANK_SPEECHES, 10);
        $this->labels = array_column($this->ranked, 'label');
    });

    it('finds a repeated phrase', function () {
        expect($this->labels)->toContain('cost of living');
    });

    it('keeps the capitals as written', function () {
        expect($this->labels)->toContain('National Anti-Corruption Commission');
    });

    it('leaves out a phrase said once', function () {
        expect($this->labels)->not->toContain('Families face');
    });

    it('ranks the best first', function () {
        $sorted = array_column($this->ranked, 'score');
        rsort($sorted);
        expect(array_column($this->ranked, 'score'))->toBe($sorted);
    });

    it('counts occurrences', function () {
        expect($this->ranked[array_search('interest rates', $this->labels, true)]['occurrences'])->toBe(3);
    });

    it('stops at the limit', function () {
        expect((new PhraseRank())->rank(PHRASE_RANK_SPEECHES, 1))->toHaveCount(1);
    });

    it('finds nothing in no text', function () {
        expect((new PhraseRank())->rank([], 10))->toBe([]);
    });
});

describe('Overlaps::remove()', function () {
    it('drops a longer copy of a better phrase', function () {
        expect(Overlaps::remove([['label' => 'cost of living'], ['label' => 'Cost of living crisis']]))->toBe([['label' => 'cost of living']]);
    });

    it('drops a part of a better phrase', function () {
        expect(Overlaps::remove([['label' => 'cost of living crisis'], ['label' => 'living']]))->toBe([['label' => 'cost of living crisis']]);
    });

    it('keeps a phrase sharing part of a word', function () {
        expect(Overlaps::remove([['label' => 'housing'], ['label' => 'house prices']]))->toHaveCount(2);
    });
});
