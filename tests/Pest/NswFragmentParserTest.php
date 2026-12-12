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
        $this->first = fn (string $paragraphs): array => ($this->parse)($paragraphs)['items'][0];
    });

    describe('with no paragraphs', function () {
        it('reads the proceeding', function () {
            expect(($this->parse)('')['proceeding'])->toBe('Bills');
        });

        it('finds no items', function () {
            expect(($this->parse)('')['items'])->toBe([]);
        });
    });

    describe('with a speech', function () {
        beforeEach(function () {
            $this->result = ($this->parse)(nsw_speech('10:24', ':27'));
        });

        it('gives it the speaker', function () {
            expect($this->result['items'][0]['speaker'])->toBe(7);
        });

        it('takes the speaker\'s heading off', function () {
            expect($this->result['items'][0]['html'])->toBe('<p>I thank the House.</p>');
        });

        it('names the speaker in full', function () {
            expect($this->result['speakers'][7]['names'])->toContain('Ms ADA EXAMPLE');
        });

        it('reads the electorate', function () {
            expect($this->result['speakers'][7]['electorate'])->toBe('Exampleton');
        });
    });

    describe('with a time', function () {
        it('reads it', function (string $time, string $seconds, ?string $expected) {
            expect(($this->first)(nsw_speech($time, $seconds))['time'])->toBe($expected);
        })->with([
            'with seconds' => ['10:24', ':27', '10:24:27'],
            'with seconds that are not' => ['12:07', ':79', '12:07:00'],
            'that is not a time' => ['25:61', ':10', null],
        ]);
    });

    describe('with a second paragraph', function () {
        it('joins it to the speech', function () {
            $more = '<p class="Normal-P" xmlns="http://www.w3.org/1999/xhtml"><span class="Normal-H">And more.</span></p>';

            expect(($this->first)(nsw_speech('10:24', ':27') . $more)['html'])->toBe('<p>I thank the House.</p><p>And more.</p>');
        });
    });

    describe('with an interjection', function () {
        it('gives it the member in the anchor', function () {
            $paragraphs = nsw_speech('10:24', ':27')
              . '<a name="member" data-mode="member" data-value="9" xmlns="http://www.w3.org/1999/xhtml"/>'
              . '<p class="Normal-P" xmlns="http://www.w3.org/1999/xhtml"><span class="Normal-H"><span class="MemberLower-H">Mr Bob Sample:</span> Hear, hear!</span></p>';

            expect(($this->parse)($paragraphs)['items'][1]['speaker'])->toBe(9);
        });
    });

    describe('with a presiding officer', function () {
        it('gives them the member in the anchor', function () {
            $paragraphs = '<a name="member" data-mode="member" data-value="41" xmlns="http://www.w3.org/1999/xhtml"/>'
              . '<p class="Normal-P" xmlns="http://www.w3.org/1999/xhtml"><span class="Normal-H"><span class="OfficeUpper-H">The SPEAKER:</span> Order!</span></p>';

            expect(($this->first)($paragraphs)['speaker'])->toBe(41);
        });
    });

    describe('with a motion', function () {
        it('keeps it as procedural text', function () {
            $motion = '<p class="SmallAt1-P" xmlns="http://www.w3.org/1999/xhtml"><span class="SmallAt1-H">That the bill be read.</span></p>';

            expect(($this->first)($motion)['kind'])->toBe('procedural');
        });
    });

    describe('with a speaker\'s heading and no text, then a motion', function () {
        it('makes no empty speech', function () {
            $motion = '<p class="SmallAt1-P" xmlns="http://www.w3.org/1999/xhtml"><span class="SmallAt1-H">That the bill be read.</span></p>';

            expect(array_column(($this->parse)(nsw_speech('10:24', ':27', '') . $motion)['items'], 'kind'))->toBe(['procedural']);
        });
    });

    describe('with markup characters', function () {
        it('escapes them', function () {
            expect(($this->first)(nsw_speech('10:24', ':27', 'Fish &amp; chips'))['html'])->toBe('<p>Fish &amp; chips</p>');
        });
    });

    describe('with italic text', function () {
        it('keeps the italics', function () {
            $italic = '<p class="Normal-P" xmlns="http://www.w3.org/1999/xhtml"><span class="Normal-H">See <span class="NormalItalicsChar-H">Example v Sample</span>.</span></p>';

            expect(($this->first)(nsw_speech('10:24', ':27') . $italic)['html'])->toContain('<i>Example v Sample</i>');
        });
    });
});
