<?php

/**
 * @file
 * The RSS feed of each member's speeches, which scripts/mprss.php writes. Uses a small fictional parliament.
 */

require_once __DIR__.'/../../../PageRenderingIntegrationTestCase.php';
require_once __DIR__.'/../../Support/ApiFixtures.php';

use OpenAustralia\TWFY\Models\Epobject;
use OpenAustralia\TWFY\Models\Hansard;

uses(PageRenderingIntegrationTestCase::class);

const MEMBER_FEED_SPEC_FILE = __DIR__.'/../../../../www/docs/rss/mp/'.ApiFixtures::REPRESENTATIVE.'.rdf';

// A feed left by an earlier run would hide that the script no longer writes one.
function member_feed_spec_remove_files(): void
{
    array_map('unlink', glob(dirname(MEMBER_FEED_SPEC_FILE).'/'.substr((string) ApiFixtures::REPRESENTATIVE, 0, 3).'*.rdf'));
}

beforeAll(function () {
    member_feed_spec_remove_files();
    ApiFixtures::create();
    Epobject::whereKey(ApiFixtures::SUBSECTION)->update(['body' => 'Children&#8217;s Example Bill']);
    Epobject::whereKey(ApiFixtures::SPEECH)->update(['body' => '<p>Let&#8217;s begin &amp; end.</p>']);
    Hansard::whereKey(ApiFixtures::SPEECH)->update(['htime' => '24:30:00']);
});

afterAll(function () {
    ApiFixtures::remove();
    member_feed_spec_remove_files();
});

describe('scripts/mprss.php', function () {
    beforeEach(function () {
        if (! is_file(MEMBER_FEED_SPEC_FILE)) {
            $this->renderPage(realpath(__DIR__.'/../../../../scripts/mprss.php'));
        }
        $this->feed = simplexml_load_file(MEMBER_FEED_SPEC_FILE);
    });

    it('names the member', function () {
        expect((string) $this->feed->channel->title)->toBe("Renée Exampleton's recent appearances (OpenAustralia.org)");
    });

    it('writes entities as characters', function (string $element, string $text) {
        expect((string) $this->feed->item->$element)->toStartWith($text);
    })->with([
        'heading' => ['title', 'Children’s Example Bill'],
        'speech' => ['description', 'Let’s begin & end.'],
    ]);

    it('gives the whole speech as HTML', function () {
        expect((string) $this->feed->item->children('content', true)->encoded)->toBe('<p>Let&#8217;s begin &amp; end.</p>');
    });

    it('dates a speech after midnight', function () {
        expect((string) $this->feed->item->children('dc', true)->date)->toBe('2026-03-05T00:30:00+00:00');
    });

    it('links to the speech', function () {
        expect((string) $this->feed->item->link)->toContain('/debates/?id='.ApiFixtures::DATE)->toContain('&m=')->not->toContain('&amp;');
    });
});
