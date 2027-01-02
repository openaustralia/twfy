<?php

/**
 * @file
 * The federal sitting days by year at /hansard, through Laravel's routes. Uses made-up debates.
 */

require_once __DIR__.'/../../../bootstrap.php';
require_once __DIR__.'/../../../../www/includes/utility.php';
require_once __DIR__.'/../../Support/MemberPageStubs.php';

use Illuminate\Support\Carbon;
use OpenAustralia\TWFY\Features\UserFeatures;
use OpenAustralia\TWFY\Models\Epobject;
use OpenAustralia\TWFY\Models\Hansard;

uses(TransactionalTestCase::class);

/**
 * Saves a heading in one house on one day, and returns it.
 */
function hansard_year_spec_heading(int $major, string $day, string $title): Hansard
{
    $text = Epobject::create(['title' => '', 'body' => $title, 'type' => 1]);

    return Hansard::create([
        'epobject_id' => $text->epobject_id,
        'gid' => 'uk.org.publicwhip/'.($major === 1 ? 'debate' : 'lords').'/'.$day.'.3.1',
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
        hansard_year_spec_heading(1, '2035-11-29', 'Earlier Made-up Bill 2035');
        hansard_year_spec_heading(1, '2036-02-26', 'Made-up Bill 2036');
        hansard_year_spec_heading(1, '2036-03-04', 'Another Made-up Bill 2036');
        hansard_year_spec_heading(101, '2036-03-04', 'Made-up Motion');
        hansard_year_spec_heading(101, '2036-03-08', 'Saturday Sitting Motion');
        $this->page = fn (string $query): string => MemberPageStubs::get('/hansard/'.$query)->getContent();
    });

    afterEach(function () {
        Carbon::setTestNow();
        laravel_spec_new_request();
    });

    it('shows the latest year without one', function () {
        expect(($this->page)(''))->toContain('Parliament debates in 2036');
    });

    it('names the year and both houses', function () {
        expect(($this->page)('?year=2036'))->toContain('Parliament debates in 2036, in the House of Representatives and the Senate');
    });

    it('names the one house shown', function () {
        expect(($this->page)('?house=senate&year=2036'))->toContain('Parliament debates in 2036, in the Senate</h2>');
    });

    it('shows every month of the year', function () {
        expect(($this->page)('?year=2036'))->toContain('>December 2036</caption>');
    });

    it('links a Representatives day to its page', function () {
        expect(($this->page)('?year=2036'))->toContain('href="/debates/?d=2036-02-26"');
    });

    it('links a Senate day to its page', function () {
        expect(($this->page)('?year=2036'))->toContain('href="/senate/?d=2036-03-08"');
    });

    describe('when both houses sat on a day', function () {
        it('links the House of Representatives', function () {
            expect(($this->page)('?year=2036'))->toContain('href="/debates/?d=2036-03-04"');
        });

        it('links the Senate', function () {
            expect(($this->page)('?year=2036'))->toContain('href="/senate/?d=2036-03-04"');
        });
    });

    it('links the one house shown', function () {
        expect(($this->page)('?house=senate&year=2036'))->toContain('href="/senate/?d=2036-03-08"');
    });

    it('leaves out the other house', function () {
        expect(($this->page)('?house=senate&year=2036'))->not->toContain('href="/debates/?d=2036-03-04"');
    });

    it('links to the previous year', function () {
        expect(($this->page)('?year=2036'))->toContain('href="http://localhost/hansard?year=2035"');
    });

    it('offers next year', function () {
        Carbon::setTestNow('2036-03-20');

        expect(($this->page)('?year=2036'))->toContain('href="http://localhost/hansard?year=2037"');
    });

    it('sends a week link to its month', function () {
        expect(MemberPageStubs::get('/hansard/?week=2036-03-04')->headers->get('Location'))->toBe('http://localhost/hansard?year=2036#March');
    });

    it('sends an old day link to its month', function () {
        expect(MemberPageStubs::get('/hansard/?d=2036-03-04&house=senate')->headers->get('Location'))->toBe('http://localhost/hansard?house=senate&year=2036#March');
    });

    it('answers 404 for no such year', function () {
        expect(MemberPageStubs::get('/hansard/?year=36')->getStatusCode())->toBe(404);
    });

    it('answers 404 for no such house', function () {
        expect(MemberPageStubs::get('/hansard/?house=assembly')->getStatusCode())->toBe(404);
    });
});

describe('GET /senate/?y=', function () {
    beforeEach(function () {
        MemberPageStubs::bind();
        hansard_year_spec_heading(1, '2036-03-04', 'Made-up Bill 2036');
        hansard_year_spec_heading(101, '2036-03-08', 'Saturday Sitting Motion');
    });

    afterEach(function () {
        laravel_spec_new_request();
    });

    it('names the house', function () {
        expect(MemberPageStubs::get('/senate/?y=2036')->getContent())->toContain('Parliament debates in 2036, in the Senate</h2>');
    });

    it('links its days to their pages', function () {
        expect(MemberPageStubs::get('/senate/?y=2036')->getContent())->toContain('href="/senate/?d=2036-03-08"');
    });

    it('leaves out the other house', function () {
        expect(MemberPageStubs::get('/senate/?y=2036')->getContent())->not->toContain('href="/debates/?d=2036-03-04"');
    });

    it('answers 404 for no such year', function () {
        expect(MemberPageStubs::get('/senate/?y=36')->getStatusCode())->toBe(404);
    });
});

describe('GET /hansard/?state=', function () {
    beforeEach(function () {
        MemberPageStubs::bind();
        hansard_year_spec_heading(1, '2036-03-04', 'Made-up Bill 2036');
        hansard_year_spec_heading(201, '2036-03-05', 'Made-up State Bill 2036');
        $this->page = fn (string $query): string => MemberPageStubs::get('/hansard/'.$query)->getContent();
    });

    afterEach(function () {
        laravel_spec_new_request();
    });

    describe('with state parliaments on', function () {
        beforeEach(function () {
            UserFeatures::setSite(UserFeatures::STATE_PARLIAMENTS, true);
        });

        it('offers each state', function () {
            expect(($this->page)('?year=2036'))->toContain('href="http://localhost/hansard?state=vic&amp;year=2036"');
        });

        it('offers no state not loaded', function () {
            expect(($this->page)('?year=2036'))->not->toContain('state=qld');
        });

        it('links to its day pages', function () {
            expect(($this->page)('?state=nsw&year=2036'))->toContain('href="/debates/?state=nsw&amp;house=assembly&amp;d=2036-03-05"');
        });

        it('leaves out the federal days', function () {
            expect(($this->page)('?state=nsw&year=2036'))->not->toContain('href="/debates/?d=2036-03-04"');
        });

        it('answers 404 for a state not loaded', function () {
            expect(MemberPageStubs::get('/hansard/?state=qld')->getStatusCode())->toBe(404);
        });
    });

    describe('with state parliaments off', function () {
        it('offers no states', function () {
            expect(($this->page)('?year=2036'))->not->toContain('state=nsw');
        });

        it('answers 404', function () {
            expect(MemberPageStubs::get('/hansard/?state=nsw')->getStatusCode())->toBe(404);
        });
    });
});
