<?php

/**
 * @file
 * The front page at / and /index.php, through Laravel's routes. Uses fictional people and made-up debates.
 */

require_once __DIR__ . '/../../../bootstrap.php';
require_once __DIR__ . '/../../../../www/includes/utility.php';
require_once __DIR__ . '/../../../../www/includes/data.php';
require_once __DIR__ . '/../../../../www/includes/easyparliament/hansardlist.php';
if (!class_exists('URL')) {
    require_once __DIR__ . '/../../../../www/includes/url.php';
}
require_once __DIR__ . '/../../Support/MemberFixtures.php';
require_once __DIR__ . '/../../Support/MemberPageStubs.php';

use OpenAustralia\TWFY\Models\Epobject;
use OpenAustralia\TWFY\Models\Hansard;

uses(TransactionalTestCase::class);

// init.php's, which specs don't load.
if (!defined('SHORTDATEFORMAT')) {
    define('SHORTDATEFORMAT', 'j M Y');
}

const FRONT_SPEC_DAY = '2036-05-06';

/**
 * Saves an item of a made-up sitting day, and returns it.
 */
function front_spec_hansard(int $major, string $id, int $htype, string $body, int $hpos, ?Hansard $section = null, ?Hansard $topic = null, int $speakerId = 0): Hansard {
    $text = Epobject::create(['title' => '', 'body' => $body, 'type' => 1]);

    return Hansard::create([
        'epobject_id' => $text->epobject_id,
        'gid' => 'uk.org.publicwhip/' . ($major === 1 ? 'debate' : 'lords') . '/' . FRONT_SPEC_DAY . '.' . $id,
        'htype' => $htype,
        'speaker_id' => $speakerId,
        'major' => $major,
        'minor' => 0,
        'section_id' => $section?->epobject_id ?? 0,
        'subsection_id' => $topic?->epobject_id ?? 0,
        'hpos' => $hpos,
        'hdate' => FRONT_SPEC_DAY,
        'htime' => '10:05:00',
        'source_url' => '',
        'proof' => false,
    ]);
}

/**
 * A made-up proceeding with one topic and one speech in it.
 */
function front_spec_proceeding(int $major, string $section, string $topic, int $speakerId = 0): void {
    $proceeding = front_spec_hansard($major, '1.1', 10, $section, 1);
    $only = front_spec_hansard($major, '1.2', 11, $topic, 2, $proceeding);
    front_spec_hansard($major, '1.3', 12, '<p>A made-up speech.</p>', 3, $proceeding, $only, $speakerId);
}

beforeEach(function () {
    global $hansardmajors, $parties;
    include __DIR__ . '/../../../../www/includes/dbtypes.php';
    MemberPageStubs::bind();
    $GLOBALS['DATA'] = new DATA();
    $GLOBALS['PAGE'] = new class {

        public function recess_message(): string {
            return '';
        }

    };
    $GLOBALS['SEARCHLOG'] = new class {

        public function popular_recent(int $count): array {
            return [];
        }

    };
    $this->page = fn (string $address = '/'): string => MemberPageStubs::get($address)->getContent();
});

afterEach(function () {
    unset($GLOBALS['DATA'], $GLOBALS['PAGE'], $GLOBALS['SEARCHLOG']);
    MemberPageStubs::restoreVisitor();
    laravel_spec_new_request();
});

describe('GET /', function () {
    it('answers 200', function () {
        expect(MemberPageStubs::get('/')->getStatusCode())->toBe(200);
    });

    it('draws inside the legacy layout', function () {
        expect(($this->page)())->toContain('[top:home:');
    });

    describe('with ?keyword=', function () {
        it('fills in the search box', function () {
            expect(($this->page)('/?keyword=made-up+levy'))->toContain('value="made-up levy"');
        });
    });

    describe('for a visitor who gave an electorate', function () {
        it('names their Representative', function () {
            MemberFixtures::term(97501, ['first_name' => 'Robin', 'last_name' => 'Frontspec', 'constituency' => 'Frontville']);
            MemberPageStubs::visitor('Frontville');

            expect(($this->page)())->toContain('Robin Frontspec');
        });
    });

    describe('with a sitting day in each house', function () {
        beforeEach(function () {
            // The legacy list looks up speakers through its own connection, which only sees rows written through it.
            getSharedTestConnection()->query("INSERT INTO member (member_id, person_id, house, title, first_name, last_name, constituency, party, entered_house, left_house) VALUES (97502, 97502, 1, '', 'Alex', 'Frontspeaker', 'Speakville', 'Example Party', '2022-05-21', '9999-12-31')");
            front_spec_proceeding(1, 'Made-up House Bills', 'Made-up House Bill 2036', 97502);
            front_spec_proceeding(101, 'Made-up Senate Motions', 'Made-up Senate Motion');
        });

        it('shows the House\'s proceeding', function () {
            expect(($this->page)())->toContain('Made-up House Bills');
        });

        it('has a column for the Senate', function () {
            expect(($this->page)())->toContain('all from the Senate');
        });

        it('shows the Senate\'s proceeding', function () {
            expect(($this->page)())->toContain('Made-up Senate Motions');
        });

        it('lists a proceeding\'s topics', function () {
            expect(($this->page)())->toContain('Made-up House Bill 2036');
        });

        it('names the first speaker', function () {
            expect(($this->page)())->toContain('Alex Frontspeaker');
        });

        it('links to the speaker\'s first speech', function () {
            expect(($this->page)())->toContain('#g1.3"');
        });

        it('dates each column', function () {
            expect(($this->page)())->toContain('6 May 2036');
        });
    });

    describe('when only the House has sat', function () {
        beforeEach(function () {
            front_spec_proceeding(1, 'Made-up House Bills', 'Made-up House Bill 2036');
        });

        it('leaves out the Senate column', function () {
            expect(($this->page)())->not->toContain('all from the Senate');
        });
    });
});

describe('GET /index.php', function () {
    it('answers 200', function () {
        expect(MemberPageStubs::get('/index.php')->getStatusCode())->toBe(200);
    });
});
