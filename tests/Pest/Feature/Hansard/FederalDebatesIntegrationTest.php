<?php

/**
 * @file
 * A federal proceeding, topic or speech at /debates/?id= and /senate/?id=, through Laravel's routes. Uses made-up debates.
 */

require_once __DIR__ . '/../../../bootstrap.php';
require_once __DIR__ . '/../../../../www/includes/data.php';
require_once __DIR__ . '/../../../../www/includes/utility.php';
require_once __DIR__ . '/../../Support/MemberPageStubs.php';

use OpenAustralia\TWFY\Models\Epobject;
use OpenAustralia\TWFY\Models\Gidredirect;
use OpenAustralia\TWFY\Models\Hansard;

uses(TransactionalTestCase::class);

/**
 * Saves an item of a made-up sitting day, and returns it.
 */
function federal_debates_spec_item(int $major, string $id, int $htype, string $body, int $hpos, ?Hansard $section = null, ?Hansard $topic = null): Hansard {
    $text = Epobject::create(['title' => '', 'body' => $body, 'type' => 1]);

    return Hansard::create([
        'epobject_id' => $text->epobject_id,
        'gid' => 'uk.org.publicwhip/' . ($major === 1 ? 'debate' : 'lords') . '/2036-03-04.' . $id,
        'htype' => $htype,
        'speaker_id' => 0,
        'major' => $major,
        'minor' => 0,
        'section_id' => $section?->epobject_id ?? 0,
        'subsection_id' => $topic?->epobject_id ?? 0,
        'hpos' => $hpos,
        'hdate' => '2036-03-04',
        'htime' => '10:05:00',
        'source_url' => '',
        'proof' => false,
    ]);
}

describe('GET /debates/?id=', function () {
    beforeEach(function () {
        MemberPageStubs::bind();
        $GLOBALS['DATA'] = new DATA();
        $bills = federal_debates_spec_item(1, '3.1', 10, 'Made-up Bills', 1);
        $second = federal_debates_spec_item(1, '3.2', 11, 'Made-up Bill 2036; Second Reading', 2, $bills);
        federal_debates_spec_item(1, '3.3', 12, '<p>I move that the made-up bill be read a second time.</p>', 3, $bills, $second);
        federal_debates_spec_item(1, '4.1', 12, '<p>Government members interjecting&#8212;</p>', 4, $bills, $second);
        $third = federal_debates_spec_item(1, '5.1', 11, 'Made-up Bill 2036; Third Reading', 5, $bills);
        federal_debates_spec_item(1, '5.2', 12, '<p>The bill is read a third time.</p>', 6, $bills, $third);
        $statements = federal_debates_spec_item(1, '7.1', 10, 'Made-up Statements', 7);
        $only = federal_debates_spec_item(1, '7.2', 11, 'Made-up Anniversary', 8, $statements);
        federal_debates_spec_item(1, '7.3', 12, '<p>A made-up statement.</p>', 9, $statements, $only);
        $later = federal_debates_spec_item(1, '9.1', 10, 'Made-up Bills', 10);
        $levy = federal_debates_spec_item(1, '9.2', 11, 'Made-up Levy Bill 2036; Second Reading', 11, $later);
        federal_debates_spec_item(1, '9.3', 12, '<p>A made-up levy.</p>', 12, $later, $levy);
        $petitions = federal_debates_spec_item(1, '11.1', 10, 'Made-up Petitions', 13);
        federal_debates_spec_item(1, '11.2', 12, '<p>A made-up petition.</p>', 14, $petitions, $petitions);
        federal_debates_spec_item(1, '11.3', 13, '<p>Made-up debate adjourned.</p>', 15, $petitions, $petitions);
        $response = federal_debates_spec_item(1, '11.4', 11, 'Made-up Petition Response', 16, $petitions);
        federal_debates_spec_item(1, '11.5', 12, '<p>A made-up response.</p>', 17, $petitions, $response);
        Gidredirect::create(['gid_from' => 'uk.org.publicwhip/debate/2036-03-04.2.9', 'gid_to' => 'uk.org.publicwhip/debate/2036-03-04.3.2', 'hdate' => '2036-03-04', 'major' => 1]);
        $this->page = fn (string $id): string => MemberPageStubs::get('/debates/?id=' . $id)->getContent();
    });

    afterEach(function () {
        unset($GLOBALS['DATA']);
        laravel_spec_new_request();
    });

    describe('when the item is a proceeding', function () {
        it('lists its topics', function () {
            expect(($this->page)('2036-03-04.3.1'))->toContain('>Made-up Bill 2036; Third Reading</a>');
        });

        it('counts each topic\'s speeches', function () {
            expect(($this->page)('2036-03-04.3.1'))->toContain('2 speeches</span>');
        });

        it('links to the next proceeding', function () {
            expect(($this->page)('2036-03-04.3.1'))->toContain('href="/debates/?id=2036-03-04.7.1" rel="next"');
        });

        it('links to its year of sitting days', function () {
            expect(($this->page)('2036-03-04.3.1'))->toContain('href="/hansard?house=representatives&amp;year=2036#March"');
        });
    });

    describe('when the proceeding has one topic', function () {
        it('lists it', function () {
            expect(($this->page)('2036-03-04.7.1'))->toContain('>Made-up Anniversary</a>');
        });
    });

    describe('when the proceeding has text under no topic', function () {
        it('shows its speeches', function () {
            expect(($this->page)('2036-03-04.11.1'))->toContain('A made-up petition.');
        });

        it('shows its procedural text', function () {
            expect(($this->page)('2036-03-04.11.1'))->toContain('Made-up debate adjourned.');
        });

        it('still lists its topics', function () {
            expect(($this->page)('2036-03-04.11.1'))->toContain('>Made-up Petition Response</a>');
        });

        it('counts its speeches', function () {
            expect(($this->page)('2036-03-04.11.1'))->toContain('1 topic · 2 speeches');
        });
    });

    describe('when the proceeding comes up again', function () {
        it('lists the later topics too', function () {
            expect(($this->page)('2036-03-04.3.1'))->toContain('>Made-up Levy Bill 2036; Second Reading</a>');
        });

        it('links later topics to the first', function () {
            expect(($this->page)('2036-03-04.9.2'))->toContain('href="/debates/?id=2036-03-04.3.1"');
        });
    });

    describe('when the item is a topic', function () {
        it('shows its speeches', function () {
            expect(($this->page)('2036-03-04.3.2'))->toContain('I move that the made-up bill be read a second time.');
        });

        it('says what the page is', function () {
            expect(($this->page)('2036-03-04.3.2'))->toContain('This is a transcript of what was said in the House of Representatives on Tuesday 4 March 2036, in the section called Made-up Bills.');
        });

        it('names its proceeding', function () {
            expect(($this->page)('2036-03-04.3.2'))->toContain('>All Made-up Bills on Tuesday 4 March 2036</a>');
        });

        it('links to the next topic', function () {
            expect(($this->page)('2036-03-04.3.2'))->toContain('href="/debates/?id=2036-03-04.5.1" rel="next"');
        });

        it('links each speech in context', function () {
            expect(($this->page)('2036-03-04.3.2'))->toContain('href="/debates/?id=2036-03-04.3.2#2036-03-04.3.3"');
        });

        it('links each speech on its own', function () {
            expect(($this->page)('2036-03-04.3.2'))->toContain('href="/debates/?id=2036-03-04.3.3"');
        });

        it('keeps legacy links to a speech', function () {
            expect(($this->page)('2036-03-04.3.2'))->toContain('id="g3.3"');
        });

        it('marks an unnamed interjection', function () {
            expect(($this->page)('2036-03-04.3.2'))->toContain('Unidentified interjection');
        });
    });

    describe('when the item is a speech', function () {
        it('links to the whole debate', function () {
            expect(($this->page)('2036-03-04.3.3'))->toContain('href="/debates/?id=2036-03-04.3.2#2036-03-04.3.3"');
        });

        it('links to the next speech', function () {
            expect(($this->page)('2036-03-04.3.3'))->toContain('href="/debates/?id=2036-03-04.4.1" rel="next"');
        });

        it('leaves out the other speeches', function () {
            expect(($this->page)('2036-03-04.3.3'))->not->toContain('Government members interjecting');
        });
    });

    describe('when it names a day', function () {
        it('lists its proceedings', function () {
            expect(MemberPageStubs::get('/debates/?d=2036-03-04')->getContent())->toContain('>Made-up Statements</a>');
        });

        it('lists their topics', function () {
            expect(MemberPageStubs::get('/debates/?d=2036-03-04')->getContent())->toContain('>Made-up Anniversary</a>');
        });

        it('shows how each topic began', function () {
            expect(MemberPageStubs::get('/debates/?d=2036-03-04')->getContent())->toContain('I move that the made-up bill be read a second time.');
        });

        it('answers 404 for a day with none', function () {
            expect(MemberPageStubs::get('/debates/?d=2036-03-05')->getStatusCode())->toBe(404);
        });

        it('answers 404 for no such date', function () {
            expect(MemberPageStubs::get('/debates/?d=2036-02-31')->getStatusCode())->toBe(404);
        });
    });

    describe('when the item is in a day', function () {
        it('links its date to the day', function () {
            expect(($this->page)('2036-03-04.3.2'))->toContain('href="/debates/?d=2036-03-04"');
        });
    });

    describe('when the item has moved', function () {
        it('sends people on, keeping their search', function () {
            expect(MemberPageStubs::get('/debates/?id=2036-03-04.2.9&s=bill')->headers->get('Location'))->toBe('http://localhost/debates/?id=2036-03-04.3.2&s=bill');
        });
    });

    describe('without a query', function () {
        it('lists the busiest debates', function () {
            expect(MemberPageStubs::get('/debates/')->getContent())->toMatch('/Busiest debates.*>Made-up Bill 2036; Second Reading<\/a>/s');
        });

        it('counts their speeches', function () {
            expect(MemberPageStubs::get('/debates/')->getContent())->toContain('Made-up Bills, 4 March 2036, 2 speeches');
        });

        it('links to the RSS feed', function () {
            expect(MemberPageStubs::get('/debates/')->getContent())->toContain('href="/debates/debates.rss"');
        });

        it('names the feed in the head', function () {
            expect(MemberPageStubs::get('/debates/')->getContent())->toContain('[rss:debates/debates.rss]');
        });

        it('shows the latest year', function () {
            expect(MemberPageStubs::get('/debates/')->getContent())->toContain('Parliament debates in 2036');
        });
    });

    describe('when it names a column of a day', function () {
        it('goes to its first item', function () {
            expect(MemberPageStubs::get('/debates/?d=2036-03-04&c=5')->headers->get('Location'))->toBe('http://localhost/debates/?id=2036-03-04.5.1');
        });

        it('goes to the day without one', function () {
            expect(MemberPageStubs::get('/debates/?d=2036-03-04&c=99')->headers->get('Location'))->toBe('http://localhost/debates/?d=2036-03-04');
        });

        it('answers 404 for no such date', function () {
            expect(MemberPageStubs::get('/debates/?d=2036-02-31&c=5')->getStatusCode())->toBe(404);
        });
    });

    it('answers 404 for no such item', function () {
        expect(MemberPageStubs::get('/debates/?id=2036-03-04.99.1')->getStatusCode())->toBe(404);
    });

    it('answers 404 for a Senate item', function () {
        expect(MemberPageStubs::get('/senate/?id=2036-03-04.3.2')->getStatusCode())->toBe(404);
    });
});

describe('GET /senate/?id=', function () {
    beforeEach(function () {
        MemberPageStubs::bind();
        $GLOBALS['DATA'] = new DATA();
        $motions = federal_debates_spec_item(101, '3.1', 10, 'Made-up Motions', 1);
        $topic = federal_debates_spec_item(101, '3.2', 11, 'Made-up Motion', 2, $motions);
        federal_debates_spec_item(101, '3.3', 12, '<p>A made-up motion.</p>', 3, $motions, $topic);
    });

    afterEach(function () {
        unset($GLOBALS['DATA']);
        laravel_spec_new_request();
    });

    it('shows a topic in the Senate', function () {
        expect(MemberPageStubs::get('/senate/?id=2036-03-04.3.2')->getContent())->toContain('>Senate</a>');
    });

    it('lists only its own busiest debates', function () {
        expect(MemberPageStubs::get('/senate/')->getContent())->toMatch('/Busiest debates.*>Made-up Motion<\/a>/s');
    });

    it('sends an old ?gid= link on', function () {
        expect(MemberPageStubs::get('/senate/?gid=2036-03-04.3.2&s=motion')->headers->get('Location'))->toBe('http://localhost/senate/?id=2036-03-04.3.2&s=motion');
    });
});
