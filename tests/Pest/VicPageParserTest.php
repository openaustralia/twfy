<?php

/**
 * @file
 * VicPageParser, against a made-up page laid out as the Parliament of Victoria's Hansard pages are. The people are
 * fictional.
 */

use OpenAustralia\TWFY\VicImport\VicPageParser;

/**
 * A fictional page: its table of contents, then its Hansard.
 */
function vic_parser_spec_page(string $hansard, string $proof = 'false'): string {
    $details = '/parliamentary-activity/hansard/hansard-details/';
    return <<<HTML
      <!DOCTYPE html><html lang="en"><head><meta charset="utf-8"></head><body><main>
      <div id="page-start" data-is-proof="$proof"></div>
      <table-of-contents title="Table of contents"><div><ul>
        <li><details><summary><h5> Commencement </h5></summary><ul><li><a href="{$details}HANSARD-1-10">Commencement</a></li></ul></details></li>
        <li><details><summary><h5> Questions without notice </h5></summary><ul>
          <li><a href="{$details}HANSARD-1-11#wysiwyg">Example roads</a></li>
          <li><a href="{$details}HANSARD-1-11#110">Pat PLACEHOLDER</a></li>
          <li><a href="{$details}HANSARD-1-12#wysiwyg">Example rail</a></li>
        </ul></details></li>
      </ul></div></table-of-contents>
      <div id="wysiwyg"><div class="HpsHansard">$hansard</div></div>
      </main></body></html>
      HTML;
}

const VIC_PARSER_SPEC_HANSARD = <<<'HTML'
  <p id="p1"><span class="HpsProceedingHeading">Questions without notice</span></p>
  <p id="p2"><span class="HpsSubjectHeading">Example roads</span></p>
  <div data-js-hook="speech-wrapper" id="110"><a data-hansard-shareable="" data-photo-url="/api/member-images/110"></a><p id="p3"><span class="HpsNormal"><span class="float-right" data-js-hook="speaker-info"><img src="/api/member-images/110" /></span><span class="HpsBy"><a href="/members/110" data-speaker-name="Pat PLACEHOLDER">Pat PLACEHOLDER (Exampleton – Minister for Examples) (14:03):</a></span> My question is to the minister.</span></p>
    <p id="p4"><span class="Indent1">A quoted line &amp; more.</span></p>
    <p id="p5"><span class="HpsNormal"><span class="HpsTerm">Members interjecting.</span></span></p>
  </div>
  <div data-js-hook="speech-wrapper" id="69X1"><p id="p6"><span class="HpsNormal"><span class="HpsBy"><a href="/members/69">The SPEAKER:</a></span> Order!</span></p></div>
  <div data-js-hook="speech-wrapper" id="9002X1"><p id="p6b"><span class="HpsNormal"><span class="HpsBy">Sam Specimen interjected.</span></span></p></div>
  <div data-js-hook="speech-wrapper" id=""><p id="p7"><span class="HpsNormal"><span class="HpsBy">The Clerk:</span> I have received a paper.</span></p></div>
  <p id="p8"><span class="HpsBold">Sam SPECIMEN</span> (Sample Region) (17:41): I move:</p>
  <p id="p9"><span class="Indent1">That the house do now adjourn.</span></p>
  <p id="p10" class="HpsDivision"><span class="HpsNormal"><span class="HpsTerm">Ayes (2): </span>Pat Placeholder, Sam Specimen</span></p>
  HTML;

describe('VicPageParser::parse()', function () {
    beforeEach(function () {
        $this->page = (new VicPageParser())->parse(vic_parser_spec_page(VIC_PARSER_SPEC_HANSARD));
        $this->speech = $this->page['items'][1];
    });

    it('reads the proceeding', function () {
        expect($this->page['proceeding'])->toBe('Questions without notice');
    });

    it('reads a subject heading as a minor heading', function () {
        expect($this->page['items'][0])->toBe(['kind' => 'minor', 'html' => 'Example roads']);
    });

    it('takes the speaker from the speech\'s id', function () {
        expect($this->speech['speaker'])->toBe(110);
    });

    it('takes the speaker\'s printed name', function () {
        expect($this->speech['speakername'])->toBe('Pat PLACEHOLDER');
    });

    it('reads the time', function () {
        expect($this->speech['time'])->toBe('14:03:00');
    });

    it('keeps the text without the speaker\'s label', function () {
        expect($this->speech['html'])->toBe('<p>My question is to the minister.</p><p class="indent">A quoted line &amp; more.</p><p><i>Members interjecting.</i></p>');
    });

    it('records the electorate without the office', function () {
        expect($this->page['speakers'][110]['electorate'])->toBe('Exampleton');
    });

    it('takes a second turn\'s speaker from the number before X', function () {
        expect($this->page['items'][2]['speaker'])->toBe(69);
    });

    it('keeps an interjection as a short speech', function () {
        expect($this->page['items'][3])->toMatchArray(['speaker' => 9002, 'speakername' => 'Sam Specimen', 'html' => '<p><i>interjected.</i></p>']);
    });

    it('gives a speech with no number no speaker', function () {
        expect($this->page['items'][4])->toMatchArray(['speaker' => null, 'speakername' => 'The Clerk']);
    });

    it('reads a speech that starts with a bold name', function () {
        expect($this->page['items'][5])->toMatchArray(['speaker' => null, 'speakername' => 'Sam SPECIMEN', 'time' => '17:41:00']);
    });

    it('keeps the following paragraphs in that speech', function () {
        expect($this->page['items'][5]['html'])->toBe('<p>I move:</p><p class="indent">That the house do now adjourn.</p>');
    });

    it('keeps a division as procedural text', function () {
        expect($this->page['items'][6])->toBe(['kind' => 'procedural', 'html' => '<p><i>Ayes (2):</i> Pat Placeholder, Sam Specimen</p>']);
    });

    it('fails for a page with no Hansard', function () {
        expect(fn () => (new VicPageParser())->parse('<html><body>Not found</body></html>'))->toThrow(RuntimeException::class);
    });
});

describe('VicPageParser::contents()', function () {
    it('lists each page once with its proceeding', function () {
        expect((new VicPageParser())->contents(vic_parser_spec_page('')))->toBe([
            ['id' => 'HANSARD-1-10', 'proceeding' => 'Commencement'],
            ['id' => 'HANSARD-1-11', 'proceeding' => 'Questions without notice'],
            ['id' => 'HANSARD-1-12', 'proceeding' => 'Questions without notice'],
        ]);
    });
});

describe('VicPageParser::isProof()', function () {
    it('is true for a proof', function () {
        expect((new VicPageParser())->isProof(vic_parser_spec_page('', 'true')))->toBeTrue();
    });

    it('is false for the final transcript', function () {
        expect((new VicPageParser())->isProof(vic_parser_spec_page('')))->toBeFalse();
    });
});
