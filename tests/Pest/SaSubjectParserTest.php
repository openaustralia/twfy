<?php

/**
 * @file
 * SaSubjectParser and SaName, against a made-up subject laid out as the Parliament of South Australia's Hansard API
 * gives one. The people are fictional.
 */

use OpenAustralia\TWFY\SaImport\SaName;
use OpenAustralia\TWFY\SaImport\SaSubjectParser;

/**
 * A fictional subject in the Hansard API's XML.
 */
function sa_parser_spec_subject(string $body, string $stage = 'published'): string {
    return <<<XML
      <!--Fictional terms.-->
      <hansard schemaVersion="4.0">
        <name>House of Assembly</name>
        <reviewStage>$stage</reviewStage>
        <proceeding uid="p1">
          <name>Question Time</name>
          <subject uid="s1">
            <name>Example Roads</name>
            <text id="t1"><heading>Example Roads</heading></text>
            $body
          </subject>
        </proceeding>
      </hansard>
      XML;
}

const SA_PARSER_SPEC_BODY = <<<'XML'
  <talker role="member" id="9001" kind="question">
    <name>Ms PLACEHOLDER</name>
    <electorate id="e1">Exampleton</electorate>
    <portfolios><portfolio id="x"><name>Shadow Minister for Examples</name></portfolio></portfolios>
    <startTime time="2026-11-26T14:03:08+10:30" />
    <text id="t2"><timeStamp time="2026-11-26T14:03:08+10:30" /><by role="member" id="9001">Ms PLACEHOLDER (Exampleton) (14:03):</by>  My question is to the minister &amp; <term>Example Bill</term>.</text>
    <text id="t3"><inserted>That the report be noted.</inserted></text>
    <text id="t4"><item sublevel="1" bullet="true">first point</item></text>
    <text id="t5"><event kind="interjection">Members interjecting:</event></text>
  </talker>
  <talker kind="speech" role="office">
    <name>The Speaker</name>
    <text id="t6"><by role="office">The SPEAKER:</by> Order!</text>
  </talker>
  <subproceeding uid="sp1">
    <name>Second Reading</name>
    <text id="t7"><heading>Second Reading</heading></text>
    <text id="t8">Adjourned debate on second reading.</text>
    <division uid="d1">
      <ayesCount>1</ayesCount>
      <data><member id="m1" vote="AYES" name="Placeholder, P." /></data>
      <text id="t9">Ayes&amp;#x9;1</text>
      <text id="t10"><table><row><cell>Placeholder, P.</cell><cell>Specimen, S.</cell></row></table></text>
    </division>
  </subproceeding>
  XML;

describe('SaSubjectParser::parse()', function () {
    beforeEach(function () {
        $this->result = (new SaSubjectParser())->parse(sa_parser_spec_subject(SA_PARSER_SPEC_BODY));
        $this->items = $this->result['items'];
    });

    it('reads the proceeding', function () {
        expect($this->result['proceeding'])->toBe('Question Time');
    });

    it('reads the subject', function () {
        expect($this->result['subject'])->toBe('Example Roads');
    });

    it('reads a published subject as final', function () {
        expect($this->result['draft'])->toBeFalse();
    });

    it('gives a speech its member number', function () {
        expect($this->items[0]['speaker'])->toBe(9001);
    });

    it('gives a speech its start time', function () {
        expect($this->items[0]['time'])->toBe('14:03:08');
    });

    it('leaves the printed speaker out of the speech', function () {
        expect($this->items[0]['html'])->toStartWith('<p>My question is to the minister &amp; <i>Example Bill</i>.</p>');
    });

    it('quotes inserted text', function () {
        expect($this->items[0]['html'])->toContain('<blockquote><p>That the report be noted.</p></blockquote>');
    });

    it('bullets a listed item', function () {
        expect($this->items[0]['html'])->toContain('<p class="item">• first point</p>');
    });

    it('italicises an interjection', function () {
        expect($this->items[0]['html'])->toEndWith('<p><i>Members interjecting:</i></p>');
    });

    it('gives an office no member number', function () {
        expect($this->items[1]['speaker'])->toBeNull();
    });

    it('keeps the office\'s name', function () {
        expect($this->items[1]['speakername'])->toBe('The Speaker');
    });

    it('lists the member who spoke', function () {
        expect($this->result['speakers'])->toBe([9001 => ['names' => ['Ms PLACEHOLDER'], 'electorate' => 'Exampleton']]);
    });

    it('leaves the subject\'s own heading out', function () {
        expect(collect($this->items)->pluck('html')->implode(''))->not->toContain('Example Roads');
    });

    it('names a subproceeding in bold', function () {
        expect($this->items[2]['html'])->toBe('<p><b>Second Reading</b></p>');
    });

    it('reads text that belongs to no one', function () {
        expect($this->items[3]['html'])->toBe('<p>Adjourned debate on second reading.</p>');
    });

    it('turns an escaped tab into a space', function () {
        expect($this->items[4]['html'])->toBe('<p>Ayes 1</p>');
    });

    it('reads a table', function () {
        expect($this->items[5]['html'])->toBe('<table><tr><td>Placeholder, P.</td><td>Specimen, S.</td></tr></table>');
    });

    it('reads nothing else', function () {
        expect($this->items)->toHaveCount(6);
    });

    describe('with a subject not published yet', function () {
        it('reads it as a draft', function () {
            expect((new SaSubjectParser())->parse(sa_parser_spec_subject('', 'proof'))['draft'])->toBeTrue();
        });
    });

    describe('with text that is not XML', function () {
        it('throws an error', function () {
            expect(fn () => (new SaSubjectParser())->parse('<html>Maintenance'))->toThrow(\InvalidArgumentException::class);
        });
    });
});

describe('SaName::parse()', function () {
    it('splits a name', function (string $printed, array $parts) {
        expect(SaName::parse($printed))->toBe($parts);
    })->with([
        'a title and last name' => ['Ms PLACEHOLDER', ['title' => 'Ms', 'first' => '', 'last' => 'Placeholder']],
        'Hon. and initials' => ['The Hon. P.Q. SPECIMEN', ['title' => 'The Hon', 'first' => 'P.Q.', 'last' => 'Specimen']],
        'an apostrophe' => ['Mr O\'EXAMPLE', ['title' => 'Mr', 'first' => '', 'last' => 'O\'Example']],
        'two last names' => ['Dr SAMPLE SPECIMEN', ['title' => 'Dr', 'first' => '', 'last' => 'Sample Specimen']],
    ]);
});
