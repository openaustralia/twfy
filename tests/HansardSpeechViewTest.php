<?php

/**
 * @file
 */

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/../www/includes/easyparliament/member.php';
require_once __DIR__ . '/../www/includes/easyparliament/HansardSpeechView.php';

/**
 * member_full_name() is otherwise defined in www/includes/utility.php, which
 * redeclares twfy_debug() that tests/bootstrap.php already stubs. MemberUrlTest.php
 * takes the same way out: a small guarded local copy.
 */
if (!function_exists('member_full_name')) {

    function member_full_name($house, $title, $first_name, $last_name, $constituency) {
        if ($house == 1 || $house == 2 || $house == 3 || $house == 4) {
            $s = $first_name . ' ' . $last_name;
            if ($title) {
                $s = $title . ' ' . $s;
            }
            return $s;
        }
        return 'ERROR';
    }

}

/**
 * HansardSpeechView's helpers for the front page's speaker chips and the debate
 * pages' speech text.
 */
class HansardSpeechViewTest extends TestCase {

    /**
     *
     */
    public function test_speakerEntry_fills_in_the_speaker_fields() {
        $entry = HansardSpeechView::speakerEntry($this->speaker(['title' => 'Senator']));

        $this->assertSame('Senator Penny Allman-Payne', $entry->name);
        $this->assertSame('PA', $entry->initials);
        $this->assertSame('/senator/?m=100931', $entry->url);
        $this->assertSame('Queensland, Australian Greens', $entry->description);
    }

    /**
     * _get_speaker() (hansardlist.php) only sets 'office' when the member holds one
     * on the debate's own date.
     */
    public function test_speakerEntry_appends_the_office_when_the_speaker_holds_one() {
        $entry = HansardSpeechView::speakerEntry($this->speaker([
            'office' => [['dept' => '', 'position' => 'Minister for Health', 'pretty' => 'Minister for Health']],
        ]));

        $this->assertSame('Queensland, Australian Greens, Minister for Health', $entry->description);
    }

    /**
     * A chair role still has a constituency on file, but they're not speaking as
     * their electorate's member while in the chair.
     */
    public function test_speakerEntry_omits_the_constituency_for_a_chair_role() {
        foreach (['Speaker', 'Deputy-Speaker', 'President', 'Deputy-President'] as $chairRole) {
            $entry = HansardSpeechView::speakerEntry($this->speaker(['party' => $chairRole]));

            $this->assertSame($chairRole, $entry->description, "for party '$chairRole'");
        }
    }

    /**
     *
     */
    public function test_speakerEntry_tolerates_an_empty_office_array() {
        $entry = HansardSpeechView::speakerEntry($this->speaker(['office' => []]));

        $this->assertSame('Queensland, Australian Greens', $entry->description);
    }

    /**
     * Callers echo the description raw, so all of it has to be escaped, not just the party.
     */
    public function test_speakerEntry_escapes_the_constituency_and_office_too() {
        $entry = HansardSpeechView::speakerEntry($this->speaker([
            'constituency' => 'Cook & Innisfail',
            'office' => [['dept' => '', 'position' => 'x', 'pretty' => 'Minister for A & B']],
        ]));

        $this->assertSame('Cook &amp; Innisfail, Australian Greens, Minister for A &amp; B', $entry->description);
    }

    /**
     * moffice.position sometimes already holds a named entity.
     */
    public function test_speakerEntry_does_not_double_escape_an_office_holding_an_entity() {
        $entry = HansardSpeechView::speakerEntry($this->speaker([
            'constituency' => 'Kingsford Smith',
            'office' => [['dept' => '', 'position' => 'x', 'pretty' => 'Minister for Veterans&rsquo; Affairs']],
        ]));

        $this->assertStringContainsString('Minister for Veterans&rsquo; Affairs', $entry->description);
        $this->assertStringNotContainsString('&amp;rsquo;', $entry->description);
    }

    /**
     *
     */
    public function test_cleanBody_handles_a_null_body_without_a_typeerror() {
        $this->assertSame('', HansardSpeechView::cleanBody(null));
    }

    /**
     *
     */
    public function test_cleanBody_marks_up_moved_motion_text() {
        $this->assertSame(
            '<p class="moved">That the bill be read a second time.</p>',
            HansardSpeechView::cleanBody('<p pwmotiontext="moved">That the bill be read a second time.</p>')
        );
    }

    /**
     *
     */
    public function test_cleanBody_marks_hansard_source_links_as_nofollow() {
        $this->assertSame(
            '<p><a rel="nofollow" href="https://parlinfo.aph.gov.au/x">source</a></p>',
            HansardSpeechView::cleanBody('<p><a href="https://parlinfo.aph.gov.au/x">source</a></p>')
        );
    }

    /**
     *
     */
    public function test_cleanBody_separates_adjacent_paragraphs_with_a_space() {
        $this->assertSame('<p>First.</p> <p>Second.</p>', HansardSpeechView::cleanBody('<p>First.</p><p>Second.</p>'));
    }

    /**
     * Browsers read "<i/>" as an <i> that never closes, italicising the rest of the page.
     */
    public function test_cleanBody_strips_stray_self_closed_italic_tags() {
        $this->assertSame(
            '<p><i>Civil penalty provision</i>  <i>authorising conduct</i></p>',
            HansardSpeechView::cleanBody('<p><i>Civil penalty provision</i> <i/> <i>authorising conduct</i></p>')
        );
    }

    /**
     *
     */
    public function test_initials_takes_the_first_letter_of_first_and_last_name() {
        $this->assertSame('LT', HansardSpeechView::initials('Lidia', 'Thorpe'));
    }

    /**
     *
     */
    public function test_initials_uppercases_and_handles_a_missing_name_gracefully() {
        $this->assertSame('PA', HansardSpeechView::initials('penny', 'allman-payne'));
        $this->assertSame('P', HansardSpeechView::initials('Penny', ''));
        $this->assertSame('', HansardSpeechView::initials('', ''));
    }

    /**
     * member.first_name and last_name are nullable columns.
     */
    public function test_initials_handles_a_null_name_without_a_typeerror() {
        $this->assertSame('T', HansardSpeechView::initials(null, 'Thorpe'));
        $this->assertSame('L', HansardSpeechView::initials('Lidia', null));
        $this->assertSame('', HansardSpeechView::initials(null, null));
    }

    /**
     * @return array<string, mixed>
     */
    private function speaker(array $overrides = []): array {
        return array_merge([
            // Senate - see member.php; 101 is the hansard *major*, a different numbering.
            'house' => 2,
            'title' => '',
            'first_name' => 'Penny',
            'last_name' => 'Allman-Payne',
            'constituency' => 'Queensland',
            'party' => 'Australian Greens',
            'url' => '/senator/?m=100931',
            'person_id' => 999999999,
            'member_id' => 100931,
        ], $overrides);
    }

}
