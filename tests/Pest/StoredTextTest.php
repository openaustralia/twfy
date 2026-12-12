<?php

use OpenAustralia\TWFY\Support\StoredText;

describe('StoredText::plain()', function () {
    it('keeps a space between paragraphs', function () {
        expect(StoredText::plain('<p>I thank the House.</p><p>And more.</p>'))->toBe('I thank the House. And more.');
    });

    it('keeps a space at a line break', function () {
        expect(StoredText::plain('First line<br/>Second line'))->toBe('First line Second line');
    });

    it('leaves words inside a tag whole', function () {
        expect(StoredText::plain('<p>A <b>bold</b>word</p>'))->toBe('A boldword');
    });

    it('decodes entities', function () {
        expect(StoredText::plain('<p>Caf&eacute;</p>'))->toBe('Café');
    });
});
