<?php

/**
 * @file
 * The words the search index holds for a piece of Hansard text.
 */

use OpenAustralia\TWFY\Search\IndexedWords;

describe('IndexedWords::of()', function () {
    it('lowers the case', function () {
        expect(IndexedWords::of('The Senate'))->toBe(['the', 'senate']);
    });

    it('splits words at tags', function () {
        expect(IndexedWords::of('<p>made</p><p>up</p>'))->toBe(['made', 'up']);
    });

    it('splits words at punctuation', function () {
        expect(IndexedWords::of("made-up, isn't it"))->toBe(['made', 'up', 'isn', 't', 'it']);
    });

    it('leaves out one- and two-digit numbers', function () {
        expect(IndexedWords::of('clause 12 of 2036'))->toBe(['clause', 'of', '2036']);
    });

    it('joins a number written with commas', function () {
        expect(IndexedWords::of('$1,500 spent'))->toBe(['1500', 'spent']);
    });

    it('drops numeric entities', function () {
        expect(IndexedWords::of('made&#8212;up'))->toBe(['made', 'up']);
    });

    it('keeps named entities as words', function () {
        expect(IndexedWords::of('bread &amp; butter'))->toBe(['bread', 'amp', 'butter']);
    });

    it('leaves out comments', function () {
        expect(IndexedWords::of('made <!-- not this --> up'))->toBe(['made', 'up']);
    });

    it('reads a lone "<" as text', function () {
        expect(IndexedWords::of('more < less'))->toBe(['more', 'less']);
    });

    it('treats other letters as spaces', function () {
        expect(IndexedWords::of('café'))->toBe(['caf']);
    });
});
