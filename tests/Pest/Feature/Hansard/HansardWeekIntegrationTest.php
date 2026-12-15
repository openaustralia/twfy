<?php

/**
 * @file
 * The federal debates by week at /hansard, through Laravel's routes. Uses made-up debates.
 */

require_once __DIR__ . '/../../../bootstrap.php';
require_once __DIR__ . '/../../../../www/includes/utility.php';
require_once __DIR__ . '/../../Support/MemberPageStubs.php';

use Illuminate\Support\Carbon;
use OpenAustralia\TWFY\Models\Epobject;
use OpenAustralia\TWFY\Models\Hansard;

uses(TransactionalTestCase::class);

/**
 * Saves a heading in one house on one day, and returns it.
 */
function hansard_week_spec_heading(int $major, string $day, string $title): Hansard {
    $text = Epobject::create(['title' => '', 'body' => $title, 'type' => 1]);

    return Hansard::create([
        'epobject_id' => $text->epobject_id,
        'gid' => 'uk.org.publicwhip/' . ($major === 1 ? 'debate' : 'lords') . '/' . $day . '.3.1',
        'htype' => 10,
        'speaker_id' => 0,
        'major' => $major,
        'minor' => 0,
        'section_id' => 0,
        'subsection_id' => 0,
        'hpos' => 1,
        'hdate' => $day,
        'htime' => null,
        'source_url' => '',
        'proof' => false,
    ]);
}

describe('GET /hansard', function () {
    beforeEach(function () {
        MemberPageStubs::bind();
        hansard_week_spec_heading(1, '2036-02-26', 'Earlier Made-up Bill 2036');
        $bill = hansard_week_spec_heading(1, '2036-03-04', 'Made-up Bill 2036');
        $reading = Epobject::create(['title' => '', 'body' => 'Made-up Second Reading', 'type' => 1]);
        Hansard::create([
            'epobject_id' => $reading->epobject_id,
            'gid' => 'uk.org.publicwhip/debate/2036-03-04.3.2',
            'htype' => 11,
            'speaker_id' => 0,
            'major' => 1,
            'minor' => 0,
            'section_id' => $bill->epobject_id,
            'subsection_id' => 0,
            'hpos' => 2,
            'hdate' => '2036-03-04',
            'htime' => null,
            'source_url' => '',
            'proof' => false,
        ]);
        hansard_week_spec_heading(101, '2036-03-08', 'Saturday Sitting Motion');
        hansard_week_spec_heading(1, '2036-03-13', 'Another Made-up Bill 2036');
        $this->page = fn (string $query): string => MemberPageStubs::get('/hansard/' . $query)->getContent();
    });

    afterEach(function () {
        Carbon::setTestNow();
        laravel_spec_new_request();
    });

    it('shows the week asked for', function () {
        expect(($this->page)('?week=2036-03-04'))->toContain('Week of 3 March 2036');
    });

    it('names the week and both houses', function () {
        expect(($this->page)('?week=2036-03-04'))->toContain('Parliament debates for the week of 3 March 2036 in the House of Representatives and the Senate');
    });

    it('names the one house shown', function () {
        expect(($this->page)('?house=senate&week=2036-03-04'))->toContain('Parliament debates for the week of 3 March 2036 in the Senate</h2>');
    });

    it('shows the week\'s month', function () {
        expect(($this->page)('?week=2036-03-04'))->toContain('>March 2036</caption>');
    });

    it('links a calendar day to its week', function () {
        expect(($this->page)('?week=2036-03-04'))->toContain('href="http://localhost/hansard?week=2036-03-13"');
    });

    it('links to the previous month', function () {
        expect(($this->page)('?week=2036-03-13'))->toContain('href="http://localhost/hansard?week=2036-02-26"');
    });

    it('offers next year', function () {
        Carbon::setTestNow('2036-03-20');

        expect(($this->page)('?week=2036-03-04'))->toContain('?week=2037-01-01');
    });

    it('steps past the last sitting month', function () {
        Carbon::setTestNow('2036-03-20');

        expect(($this->page)('?week=2036-03-13'))->toContain('href="http://localhost/hansard?week=2036-04-01"');
    });

    it('links a Representatives debate', function () {
        expect(($this->page)('?week=2036-03-04'))->toContain('href="/debates/?id=2036-03-04.3.1"');
    });

    it('opens the day asked for', function () {
        expect(($this->page)('?week=2036-03-04'))->toMatch('/<details class="group"\s+open\s*>/');
    });

    it('opens no day without one', function () {
        expect(($this->page)(''))->not->toMatch('/<details class="group"\s+open\s*>/');
    });

    it('lists a debate\'s topics', function () {
        expect(($this->page)('?week=2036-03-04'))->toContain('>Made-up Second Reading</a>');
    });

    it('links a topic to its page', function () {
        expect(($this->page)('?week=2036-03-04'))->toContain('href="/debates/?id=2036-03-04.3.2"');
    });

    it('links a Senate debate', function () {
        expect(($this->page)('?week=2036-03-04'))->toContain('href="/senate/?id=2036-03-08.3.1"');
    });

    it('shows a weekend day with a sitting', function () {
        expect(($this->page)('?week=2036-03-04'))->toContain('Saturday 8 March 2036');
    });

    it('leaves out a weekend day without one', function () {
        expect(($this->page)('?week=2036-03-04'))->not->toContain('Sunday 9 March 2036');
    });

    it('leaves out a weekend the house didn\'t sit', function () {
        expect(($this->page)('?week=2036-03-13'))->not->toContain('Saturday 14 March 2036');
    });

    it('sends an old day link to its week', function () {
        expect(MemberPageStubs::get('/hansard/?d=2036-03-04')->headers->get('Location'))->toBe('http://localhost/hansard?week=2036-03-04');
    });

    it('answers 404 for no such house', function () {
        expect(MemberPageStubs::get('/hansard/?house=assembly')->getStatusCode())->toBe(404);
    });
});
