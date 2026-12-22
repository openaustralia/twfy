<?php

/**
 * @file
 * The front page's views. Uses fictional people and debates.
 */

require_once __DIR__ . '/../../../bootstrap.php';
require_once __DIR__ . '/../../Support/ViewTestCase.php';
require_once __DIR__ . '/../../../../www/includes/easyparliament/HansardSpeechView.php';

uses(ViewTestCase::class);

/**
 * A speaker chip's data, with no avatar, description or link unless given.
 */
function front_spec_speaker(array $overrides = []): HansardSpeakerRosterEntry {
    $entry = new HansardSpeakerRosterEntry();
    $entry->name = 'Alex Example';
    $entry->initials = 'AE';
    $entry->url = null;
    $entry->avatarUrl = null;
    $entry->description = null;
    $entry->firstSpeechUrl = null;
    foreach ($overrides as $key => $value) {
        $entry->$key = $value;
    }
    return $entry;
}

/**
 * One latest activity item, with no topics or speakers unless given.
 */
function front_spec_item(array $overrides = []): array {
    return $overrides + ['title' => 'Bills', 'topics' => [], 'moreTopicsCount' => 0, 'speakers' => [], 'moreSpeakersCount' => 0];
}

/**
 * A House column of latest activity.
 */
function front_spec_column(array $overrides = []): string {
    return view('front.latest-activity-column', $overrides + [
        'chamberName' => 'House of Representatives',
        'iconColorClass' => 'text-green-700',
        'date' => '20 Aug 2026',
        'items' => [],
        'dayUrl' => '/debates/?d=2026-08-20',
        'viewAllLabel' => 'the House',
    ])->render();
}

/**
 * The speaker chips for some speakers.
 */
function front_spec_chips(array $speakers, ?int $moreCount = null): string {
    return view('front.speaker-chips', ['speakers' => $speakers] + ($moreCount === null ? [] : ['moreCount' => $moreCount]))->render();
}

describe('the search hero', function () {
    it('searches the search page', function () {
        expect(view('front.search-hero', ['searchUrl' => '/search/', 'keyword' => '', 'popularSearchesLabel' => null])->render())->toContain('action="/search/"');
    });

    it('fills in the keyword', function () {
        expect(view('front.search-hero', ['searchUrl' => '/search/', 'keyword' => 'budget', 'popularSearchesLabel' => null])->render())->toContain('value="budget"');
    });

    it('escapes the keyword', function () {
        expect(view('front.search-hero', ['searchUrl' => '/search/', 'keyword' => '"><b>', 'popularSearchesLabel' => null])->render())->toContain('value="&quot;&gt;&lt;b&gt;"');
    });

    it('leaves out popular searches without any', function () {
        expect(view('front.search-hero', ['searchUrl' => '/search/', 'keyword' => '', 'popularSearchesLabel' => null])->render())->not->toContain('Popular searches today');
    });

    it('shows popular searches', function () {
        expect(view('front.search-hero', ['searchUrl' => '/search/', 'keyword' => '', 'popularSearchesLabel' => '<a href="/search/?s=house">house</a>'])->render())
          ->toContain('Popular searches today: <a href="/search/?s=house">house</a>');
    });
});

describe('the Representative card', function () {
    describe('with a known member', function () {
        beforeEach(function () {
            $this->html = view('front.mp-card', ['block' => ['mode' => 'known', 'mpName' => 'Alex Example', 'former' => '', 'mpUrl' => '/mp/?m=1', 'changeUrl' => '/user/changepc/']])->render();
        });

        it('names them', function () {
            expect($this->html)->toContain('Alex Example');
        });

        it('links to them', function () {
            expect($this->html)->toContain('href="/mp/?m=1"');
        });

        it('offers a change', function () {
            expect($this->html)->toContain('href="/user/changepc/"');
        });

        it('has no postcode form', function () {
            expect($this->html)->not->toContain('<form');
        });
    });

    it('says when they no longer sit', function () {
        expect(view('front.mp-card', ['block' => ['mode' => 'known', 'mpName' => 'Sam Example', 'former' => 'former', 'mpUrl' => '/mp/?m=2', 'changeUrl' => '/user/changepc/']])->render())
          ->toContain('your former Federal Representative');
    });

    it('asks for a postcode without one', function () {
        expect(view('front.mp-card', ['block' => ['mode' => 'form', 'mpUrl' => '/mp/']])->render())->toContain('<form action="/mp/"');
    });
});

describe('the feature row', function () {
    beforeEach(function () {
        $this->html = view('front.feature-row', [
            'mpBlock' => ['mode' => 'form', 'mpUrl' => '/mp/'],
            'hansardUrl' => '/hansard/',
            'emailAlertUrl' => '/alert/?keyword=budget',
            'emailAlertText' => "Get notified when 'budget' is mentioned in Parliament.",
        ])->render();
    });

    it('has the postcode card', function () {
        expect($this->html)->toContain('Track Your Reps');
    });

    it('links to the debates', function () {
        expect($this->html)->toContain('href="/hansard/"');
    });

    it('links to alerts', function () {
        expect($this->html)->toContain('href="/alert/?keyword=budget"');
    });

    it('describes the alert', function () {
        expect($this->html)->toContain('Get notified when &#039;budget&#039; is mentioned in Parliament.');
    });

    it('shows each icon', function (string $emoji) {
        expect($this->html)->toContain($emoji);
    })->with(['👤', '📜', '✉️']);
});

describe('a latest activity column', function () {
    it('names the chamber', function () {
        expect(front_spec_column())->toContain('House of Representatives');
    });

    it('colours the icon', function () {
        expect(front_spec_column())->toContain('text-green-700');
    });

    it('shows its own sitting date', function () {
        expect(front_spec_column())->toContain('20 Aug 2026');
    });

    it('links to the whole day', function () {
        expect(front_spec_column())->toContain('href="/debates/?d=2026-08-20"');
    });

    it('shows a heading as plain text', function () {
        expect(front_spec_column(['items' => [front_spec_item(['title' => 'Bills'])]]))->toContain('<p class="font-semibold text-slate-900">Bills</p>');
    });

    it('links each topic to its page', function () {
        $item = front_spec_item(['topics' => [['title' => 'Example Amendment Bill 2026', 'url' => '/debates/?id=2026-08-20.17.1']]]);

        expect(front_spec_column(['items' => [$item]]))->toContain('href="/debates/?id=2026-08-20.17.1"');
    });

    it('counts the topics left out', function () {
        $item = front_spec_item(['topics' => [['title' => 'Example Bill', 'url' => '/debates/?id=1']], 'moreTopicsCount' => 3]);

        expect(front_spec_column(['items' => [$item]]))->toContain('+3 more');
    });

    it('has no topic list without topics', function () {
        expect(front_spec_column(['items' => [front_spec_item()]]))->not->toContain('<ul class="mt-1');
    });

    it('shows who spoke', function () {
        $item = front_spec_item(['speakers' => [front_spec_speaker(['firstSpeechUrl' => '/debates/?id=2026-08-20.17.1#g17.2'])]]);

        expect(front_spec_column(['items' => [$item]]))->toContain('href="/debates/?id=2026-08-20.17.1#g17.2"');
    });

    it('has no chips without speakers', function () {
        expect(front_spec_column(['items' => [front_spec_item()]]))->not->toContain('grid-cols-2 gap-x-3');
    });
});

describe('the speaker chips', function () {
    it('shows an avatar', function () {
        expect(front_spec_chips([front_spec_speaker(['avatarUrl' => '/images/mpsL/1.jpg'])]))->toContain('src="/images/mpsL/1.jpg"');
    });

    it('shows initials without an avatar', function () {
        expect(front_spec_chips([front_spec_speaker()]))->toContain('AE');
    });

    it('shows no image without an avatar', function () {
        expect(front_spec_chips([front_spec_speaker()]))->not->toContain('<img');
    });

    // HansardSpeechView escapes the description, so it isn't escaped again.
    it('shows the description as a tooltip', function () {
        expect(front_spec_chips([front_spec_speaker(['description' => 'Example &amp; Co, Example State'])]))->toContain('title="Example &amp; Co, Example State"');
    });

    it('has no tooltip without a description', function () {
        expect(front_spec_chips([front_spec_speaker()]))->not->toContain('title=');
    });

    it('keeps the speaking order', function () {
        $html = front_spec_chips([front_spec_speaker(['name' => 'First Example']), front_spec_speaker(['name' => 'Second Example'])]);

        expect(strpos($html, 'First Example'))->toBeLessThan(strpos($html, 'Second Example'));
    });

    it('links to the first speech', function () {
        expect(front_spec_chips([front_spec_speaker(['firstSpeechUrl' => '/debates/?id=1#g2'])]))->toContain('href="/debates/?id=1#g2"');
    });

    // The link has no title of its own, so the li's tooltip still shows.
    it('labels the link for screen readers', function () {
        expect(front_spec_chips([front_spec_speaker(['firstSpeechUrl' => '/debates/?id=1#g2'])]))->toContain('aria-label="See Alex Example\'s first speech here"');
    });

    it('is plain text without a link', function () {
        expect(front_spec_chips([front_spec_speaker()]))->not->toContain('<a href');
    });

    it('counts the speakers left out', function () {
        expect(front_spec_chips([front_spec_speaker()], 4))->toContain('+4 more');
    });

    it('has no count unless given', function () {
        expect(front_spec_chips([front_spec_speaker()]))->not->toContain('more</li>');
    });
});

describe('the charity callout', function () {
    beforeEach(function () {
        $this->html = view('front.about-this-site', ['aboutUrl' => '/about/'])->render();
    });

    it('links to the about page', function () {
        expect($this->html)->toContain('href="/about/"');
    });

    it('links to donations', function () {
        expect($this->html)->toContain('https://donate.oaf.org.au/');
    });
});
