<?php

/**
 * @file
 * The RSS feed of each member's speeches, which scripts/mprss.php writes. Uses a small fictional parliament.
 */

require_once __DIR__.'/../../../PageRenderingIntegrationTestCase.php';
require_once __DIR__.'/../../Support/ApiFixtures.php';

use OpenAustralia\TWFY\Models\Epobject;

uses(PageRenderingIntegrationTestCase::class);

const MEMBER_FEED_SPEC_FILE = __DIR__.'/../../../../www/docs/rss/mp/'.ApiFixtures::REPRESENTATIVE.'.rdf';

beforeAll(function () {
    ApiFixtures::create();
    Epobject::whereKey(ApiFixtures::SUBSECTION)->update(['body' => 'Children&#8217;s Example Bill']);
    Epobject::whereKey(ApiFixtures::SPEECH)->update(['body' => '<p>Let&#8217;s begin &amp; end.</p>']);
});

afterAll(function () {
    ApiFixtures::remove();
    array_map('unlink', glob(dirname(MEMBER_FEED_SPEC_FILE).'/'.substr((string) ApiFixtures::REPRESENTATIVE, 0, 3).'*.rdf'));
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

    it('gives the heading and text of a speech as characters, not entities', function () {
        expect((string) $this->feed->item->title)->toStartWith('Children’s Example Bill')
            ->and((string) $this->feed->item->description)->toBe('Let’s begin & end.');
    });

    it('gives the whole speech as HTML', function () {
        expect((string) $this->feed->item->children('content', true)->encoded)->toBe('<p>Let&#8217;s begin &amp; end.</p>');
    });

    it('links to the speech', function () {
        expect((string) $this->feed->item->link)->toContain('/debates/?id='.ApiFixtures::DATE)->toContain('&m=')->not->toContain('&amp;');
    });
});
