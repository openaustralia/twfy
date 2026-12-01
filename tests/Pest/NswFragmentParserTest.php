<?php

/**
 * @file
 * Reading a NSW Hansard fragment into headings, speeches and procedural text. The fragments are made up, with
 * fictional people.
 */

use OpenAustralia\TWFY\NswImport\NswFragmentParser;

/**
 * A fragment with the given paragraphs in its body, and one talker.
 */
function nsw_fragment(string $paragraphs): string {
    return '<hansard><hansard.header><draft>true</draft></hansard.header><chamber.xscript><fragment.data><proceeding>'
      . '<proceedinginfo><text>Bills</text></proceedinginfo><topic><speech><talk.start><talker><id>7</id>'
      . '<name>Ms ADA EXAMPLE</name><electorate>Exampleton</electorate></talker></talk.start></speech></topic>'
      . '</proceeding></fragment.data><fragment.text><body>' . $paragraphs . '</body></fragment.text></chamber.xscript></hansard>';
}

/**
 * A paragraph that starts a speech by member 7, at a time.
 */
function nsw_speech(string $time, string $seconds, string $text = 'I thank the House.'): string {
    return '<p class="Normal-P" xmlns="http://www.w3.org/1999/xhtml"><span class="Normal-H">'
      . '<span class="MemberSpeech-H" data-value="7">Ms ADA EXAMPLE</span><span class="GeneralBold-H"> (</span>'
      . '<span class="Electorate-H">Exampleton</span><span class="GeneralBold-H">) (</span>'
      . '<span class="Time-H">' . $time . '</span><span class="HiddenTime-H">' . $seconds . '</span>'
      . '<span class="GeneralBold-H">):</span>  ' . $text . '</span></p>';
}

describe('NswFragmentParser::parse()', function () {
    beforeEach(function () {
        $this->parse = fn (string $paragraphs): array => (new NswFragmentParser())->parse(nsw_fragment($paragraphs));
    });

    it('reads the proceeding', function () {
        expect(($this->parse)('')['proceeding'])->toBe('Bills');
    });

    it('reads that the text is a draft', function () {
        expect(($this->parse)('')['draft'])->toBeTrue();
    });

    it('reads a speech\'s speaker', function () {
        expect(($this->parse)(nsw_speech('10:24', ':27'))['items'][0]['speaker'])->toBe(7);
    });

    it('takes the speaker\'s heading off the text', function () {
        expect(($this->parse)(nsw_speech('10:24', ':27'))['items'][0]['html'])->toBe('<p>I thank the House.</p>');
    });

    it('reads a speech\'s time', function () {
        expect(($this->parse)(nsw_speech('10:24', ':27'))['items'][0]['time'])->toBe('10:24:27');
    });

    it('treats seconds that are not seconds as none', function () {
        expect(($this->parse)(nsw_speech('12:07', ':79'))['items'][0]['time'])->toBe('12:07:00');
    });

    it('treats a time that is not a time as none', function () {
        expect(($this->parse)(nsw_speech('25:61', ':10'))['items'][0]['time'])->toBeNull();
    });

    it('names the speaker in full from the structured part', function () {
        expect(($this->parse)(nsw_speech('10:24', ':27'))['speakers'][7]['names'])->toContain('Ms ADA EXAMPLE');
    });

    it('reads the speaker\'s electorate', function () {
        expect(($this->parse)(nsw_speech('10:24', ':27'))['speakers'][7]['electorate'])->toBe('Exampleton');
    });

    it('adds a following paragraph to the same speech', function () {
        $items = ($this->parse)(nsw_speech('10:24', ':27') . '<p class="Normal-P" xmlns="http://www.w3.org/1999/xhtml"><span class="Normal-H">And more.</span></p>')['items'];

        expect($items[0]['html'])->toBe('<p>I thank the House.</p><p>And more.</p>');
    });

    it('gives an interjection the member in the anchor before it', function () {
        $paragraphs = nsw_speech('10:24', ':27')
          . '<a name="member" data-mode="member" data-value="9" xmlns="http://www.w3.org/1999/xhtml"/>'
          . '<p class="Normal-P" xmlns="http://www.w3.org/1999/xhtml"><span class="Normal-H"><span class="MemberLower-H">Mr Bob Sample:</span> Hear, hear!</span></p>';

        expect(($this->parse)($paragraphs)['items'][1]['speaker'])->toBe(9);
    });

    it('reads a presiding officer from the office label', function () {
        $paragraphs = '<a name="member" data-mode="member" data-value="41" xmlns="http://www.w3.org/1999/xhtml"/>'
          . '<p class="Normal-P" xmlns="http://www.w3.org/1999/xhtml"><span class="Normal-H"><span class="OfficeUpper-H">The SPEAKER:</span> Order!</span></p>';

        expect(($this->parse)($paragraphs)['items'][0]['speaker'])->toBe(41);
    });

    it('keeps a motion as procedural text', function () {
        $items = ($this->parse)('<p class="SmallAt1-P" xmlns="http://www.w3.org/1999/xhtml"><span class="SmallAt1-H">That the bill be read.</span></p>')['items'];

        expect($items[0]['kind'])->toBe('procedural');
    });

    it('escapes text that has markup characters', function () {
        $items = ($this->parse)(nsw_speech('10:24', ':27', 'Fish &amp; chips'))['items'];

        expect($items[0]['html'])->toBe('<p>Fish &amp; chips</p>');
    });

    it('keeps italic text as italics', function () {
        $paragraphs = '<p class="Normal-P" xmlns="http://www.w3.org/1999/xhtml"><span class="Normal-H">See <span class="NormalItalicsChar-H">Example v Sample</span>.</span></p>';

        expect(($this->parse)(nsw_speech('10:24', ':27') . $paragraphs)['items'][0]['html'])->toContain('<i>Example v Sample</i>');
    });
});
