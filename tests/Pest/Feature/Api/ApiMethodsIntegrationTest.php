<?php

/**
 * @file
 * Each API method over HTTP, against a small fictional parliament.
 *
 * Specs marked skip describe behaviour the API should have and doesn't yet; the reason says what it does instead.
 */

require_once __DIR__.'/../../../PageRenderingIntegrationTestCase.php';
require_once __DIR__.'/../../Support/ApiServer.php';
require_once __DIR__.'/../../Support/ApiFixtures.php';

use Illuminate\Support\Facades\File;
use OpenAustralia\TWFY\Models\Member;
use OpenAustralia\TWFY\Models\Personinfo;

uses(PageRenderingIntegrationTestCase::class);

beforeAll(fn () => ApiFixtures::create());
afterAll(fn () => ApiFixtures::remove());

/**
 * The JSON a method answers with, decoded, called with the first fictional key.
 *
 * @param  array<string, string>  $query
 *                                        The other query variables.
 */
function api_methods_spec(string $method, array $query = []): mixed
{
    return json_decode(ApiServer::get("/api/$method", ['key' => ApiFixtures::KEY] + $query)['body'], true);
}

/**
 * The person ids in a list of members.
 */
function api_methods_spec_people(mixed $members): array
{
    return is_array($members) ? array_map('intval', array_column($members, 'person_id')) : [];
}

describe('getRepresentatives', function () {
    it('lists sitting Representatives', function () {
        expect(api_methods_spec_people(api_methods_spec('getRepresentatives')))->toContain(ApiFixtures::REPRESENTATIVE);
    });

    it('leaves out former ones', function () {
        expect(api_methods_spec_people(api_methods_spec('getRepresentatives')))->not->toContain(ApiFixtures::FORMER_REPRESENTATIVE);
    });

    it('leaves out Senators', function () {
        expect(api_methods_spec_people(api_methods_spec('getRepresentatives')))->not->toContain(ApiFixtures::SENATOR);
    });

    it('gives their offices', function () {
        $rep = collect(api_methods_spec('getRepresentatives'))->firstWhere('person_id', (string) ApiFixtures::REPRESENTATIVE);

        expect($rep['office'][0]['position'])->toBe('Minister for Examples');
    });

    it('gives the full name twice', function () {
        $rep = collect(api_methods_spec('getRepresentatives'))->firstWhere('person_id', (string) ApiFixtures::REPRESENTATIVE);

        expect([$rep['full_name'], $rep['name']])->toBe(["Ren\u{e9}e Exampleton", "Ren\u{e9}e Exampleton"]);
    });

    describe('with search', function () {
        it('finds by last name', function () {
            expect(api_methods_spec_people(api_methods_spec('getRepresentatives', ['search' => 'Exampleton'])))->toBe([ApiFixtures::REPRESENTATIVE]);
        });
    });

    describe('with party', function () {
        it('finds by party', function () {
            expect(api_methods_spec_people(api_methods_spec('getRepresentatives', ['party' => 'Example Party'])))->toContain(ApiFixtures::REPRESENTATIVE);
        });
    });

    describe('with postcode', function () {
        it('finds the division\'s member', function () {
            expect(api_methods_spec_people(api_methods_spec('getRepresentatives', ['postcode' => ApiFixtures::POSTCODE])))->toBe([ApiFixtures::REPRESENTATIVE]);
        });

        it('refuses a postcode it does not know', function () {
            expect(api_methods_spec('getRepresentatives', ['postcode' => '9997']))->toBe(['error' => 'Unknown postcode']);
        });

        it('refuses one that is not a postcode', function () {
            expect(api_methods_spec('getRepresentatives', ['postcode' => '12']))->toBe(['error' => 'Invalid postcode']);
        });
    });

    describe('with date', function () {
        it('lists who sat then', function () {
            expect(api_methods_spec_people(api_methods_spec('getRepresentatives', ['date' => '2006-01-01'])))->toContain(ApiFixtures::FORMER_REPRESENTATIVE);
        });

        it('refuses a date it cannot read', function () {
            expect(api_methods_spec('getRepresentatives', ['date' => 'not a date']))->toBe(['error' => 'Invalid date format']);
        });
    });
});

describe('getRepresentative', function () {
    describe('with id', function () {
        it('lists their terms', function () {
            expect(api_methods_spec_people(api_methods_spec('getRepresentative', ['id' => (string) ApiFixtures::REPRESENTATIVE])))->toBe([ApiFixtures::REPRESENTATIVE]);
        });

        it('refuses an id it does not know', function () {
            expect(api_methods_spec('getRepresentative', ['id' => '9819999']))->toBe(['error' => 'Unknown person ID']);
        });
    });

    describe('with division', function () {
        it('gives one member, not a list', function () {
            expect(api_methods_spec('getRepresentative', ['division' => ApiFixtures::DIVISION])['person_id'])->toBe((string) ApiFixtures::REPRESENTATIVE);
        });

        it('refuses a division it does not know', function () {
            expect(api_methods_spec('getRepresentative', ['division' => 'Nowhereville']))->toHaveKey('error');
        });
    });
});

describe('getSenators', function () {
    it('lists sitting Senators', function () {
        expect(api_methods_spec_people(api_methods_spec('getSenators')))->toContain(ApiFixtures::SENATOR);
    });

    it('leaves out Representatives', function () {
        expect(api_methods_spec_people(api_methods_spec('getSenators')))->not->toContain(ApiFixtures::REPRESENTATIVE);
    });

    it('finds by state', function () {
        expect(api_methods_spec_people(api_methods_spec('getSenators', ['state' => 'Tasmania'])))->toBe([ApiFixtures::SENATOR]);
    });

    it('finds by name', function () {
        expect(api_methods_spec_people(api_methods_spec('getSenators', ['search' => 'Senatorspec'])))->toBe([ApiFixtures::SENATOR]);
    });

    it('finds by party', function () {
        expect(api_methods_spec_people(api_methods_spec('getSenators', ['party' => 'Another Party'])))->toBe([ApiFixtures::SENATOR]);
    });

    describe('by a state\'s name or code', function () {
        afterEach(fn () => Member::where('person_id', ApiFixtures::SENATOR)->update(['constituency' => 'Tasmania']));

        it('finds them', function (string $state, string $held) {
            Member::where('person_id', ApiFixtures::SENATOR)->update(['constituency' => $held]);

            expect(api_methods_spec_people(api_methods_spec('getSenators', ['state' => $state])))->toBe([ApiFixtures::SENATOR]);
        })->with([
            'the code for a state held by name' => ['QLD', 'Queensland'],
            'the name for a state held by code' => ['New South Wales', 'NSW'],
            'part of a name' => ['queens', 'Queensland'],
        ]);
    });
});

describe('getSenator', function () {
    it('gives their terms', function () {
        expect(api_methods_spec_people(api_methods_spec('getSenator', ['id' => (string) ApiFixtures::SENATOR])))->toBe([ApiFixtures::SENATOR]);
    });

    it('gives their photo, as getSenators does', function () {
        $photo = __DIR__.'/../../../../www/docs/images/mps/'.ApiFixtures::SENATOR.'.jpg';
        File::put($photo, '');
        try {
            $image = api_methods_spec('getSenator', ['id' => (string) ApiFixtures::SENATOR])[0]['image'] ?? null;
        } finally {
            File::delete($photo);
        }
        expect($image)->toContain((string) ApiFixtures::SENATOR);
    });

    it('refuses an id it does not know', function () {
        expect(api_methods_spec('getSenator', ['id' => '9819999']))->toHaveKey('error');
    });
});

describe('the links of one person', function () {
    beforeEach(function () {
        $this->links = Personinfo::whereIn('person_id', [ApiFixtures::REPRESENTATIVE, ApiFixtures::SENATOR]);
    });

    afterEach(fn () => $this->links->update(['lastupdate' => '2026-01-02 12:00:00']));

    it('count as a change when they change', function (string $method, array $query) {
        $this->links->update(['lastupdate' => '2036-05-06 12:00:00']);
        $headers = ApiServer::get("/api/$method", ['key' => ApiFixtures::KEY] + $query)['headers'];
        expect($headers['last-modified'])->toContain('06 May 2036');
    })->with([
        'by id' => ['getRepresentative', ['id' => (string) ApiFixtures::REPRESENTATIVE]],
        'by division' => ['getRepresentative', ['division' => ApiFixtures::DIVISION]],
        'for a Senator' => ['getSenator', ['id' => (string) ApiFixtures::SENATOR]],
    ]);

    it('has those we know', function (string $method, array $query) {
        $answer = api_methods_spec($method, $query);
        expect(array_intersect_key($answer[0] ?? $answer, array_flip(['website', 'twitter', 'facebook'])))
            ->toBe(['website' => 'https://testvale.example/?a=1&b=2', 'twitter' => 'https://twitter.example/testvale']);
    })->with([
        'a Representative by id' => ['getRepresentative', ['id' => (string) ApiFixtures::REPRESENTATIVE]],
        'a Representative by division' => ['getRepresentative', ['division' => ApiFixtures::DIVISION]],
        'a Senator' => ['getSenator', ['id' => (string) ApiFixtures::SENATOR]],
    ]);
});

describe('getDivisions', function () {
    it('lists the divisions', function () {
        expect(array_column(api_methods_spec('getDivisions'), 'name'))->toContain(ApiFixtures::DIVISION);
    });

    it('finds by postcode', function () {
        expect(api_methods_spec('getDivisions', ['postcode' => ApiFixtures::POSTCODE]))->toBe([['name' => ApiFixtures::DIVISION]]);
    });

    it('finds by name', function () {
        expect(api_methods_spec('getDivisions', ['search' => 'Testv']))->toBe([['name' => ApiFixtures::DIVISION]]);
    });
});

describe('getDebates', function () {
    describe('with type and date', function () {
        beforeEach(function () {
            $this->day = api_methods_spec('getDebates', ['type' => 'representatives', 'date' => ApiFixtures::DATE]);
        });

        it('lists the day\'s debates', function () {
            expect($this->day[0]['entry']['body'] ?? null)->toBe('');
        });

        it('gives each debate its gid', function () {
            expect($this->day[0]['entry']['gid'])->toBe(ApiFixtures::DATE.'.1.1');
        });

        it('lists the parts of a debate', function () {
            expect($this->day[0]['subs'][0]['gid'])->toBe(ApiFixtures::DATE.'.2.1');
        });

        it('links each part', function () {
            expect($this->day[0]['subs'][0]['listurl'])->toBe('/debates/?id='.ApiFixtures::DATE.'.2.1');
        });

        it('says a part is final', function () {
            expect($this->day[0]['subs'][0]['proof'])->toBeFalse();
        });
    });

    it('says when a day has nothing', function () {
        expect(api_methods_spec('getDebates', ['type' => 'senate', 'date' => ApiFixtures::DATE]))->toBe(['error' => 'No data to display']);
    });

    it('refuses an unknown type', function () {
        expect(api_methods_spec('getDebates', ['type' => 'assembly']))->toBe(['error' => 'Unknown type']);
    });

    it('needs a type', function () {
        expect(api_methods_spec('getDebates', ['date' => ApiFixtures::DATE]))->toBe(['error' => 'You must supply a type']);
    });

    it('needs more than a type', function () {
        expect(api_methods_spec('getDebates', ['type' => 'senate']))->toBe(['error' => 'That is not a valid search.']);
    });

    it('refuses what it cannot find', function (array $query, int $status, string $message) {
        $response = ApiServer::get('/api/getDebates', ['key' => ApiFixtures::KEY, 'type' => 'representatives'] + $query);

        expect($response['status'])->toBe($status)->and($response['body'])->toContain($message);
    })->with([
        'a date in words' => [['date' => '8 April'], 400, 'of the right format (YYYY-MM-DD)'],
        'a day that does not exist' => [['date' => '2026-02-30'], 400, 'a valid date'],
        'an unknown speech' => [['gid' => '2026-03-01.99.99'], 404, 'there is no Hansard object with a gid of'],
    ]);

    it('gives a speech\'s debate by gid', function () {
        expect(api_methods_spec('getDebates', ['type' => 'representatives', 'gid' => ApiFixtures::DATE.'.3.1'])[0]['gid'])->toBe(ApiFixtures::DATE.'.1.1');
    });

    it('gives a debate by its own gid', function () {
        expect(api_methods_spec('getDebates', ['type' => 'representatives', 'gid' => ApiFixtures::DATE.'.1.1']))->toBeArray();
    })->skip('Returns an empty body, labelled text/html.');

    it('gives a year\'s sitting days', function () {
        expect(api_methods_spec('getDebates', ['type' => 'representatives', 'year' => '2026']))->toBe(['url' => '/debates/', 'dates' => [ApiFixtures::DATE]]);
    });
});

describe('getHansard', function () {
    describe('with an index', function () {
        beforeEach(function () {
            if (! class_exists('XapianWritableDatabase')) {
                $this->markTestSkipped('PHP has no Xapian extension here');
            }
            ApiFixtures::indexSpeeches();
        });

        afterEach(fn () => ApiFixtures::removeIndex());

        it('gives each page its own speech', function (string $page, string $gid) {
            $found = api_methods_spec('getHansard', ['search' => 'opened', 'num' => '1', 'page' => $page]);

            expect(array_column($found['rows'], 'gid'))->toBe([$gid]);
        })->with([
            'first' => ['1', ApiFixtures::LATER_DATE.'.1.1'],
            'second' => ['2', ApiFixtures::DATE.'.3.1'],
        ]);

        it('counts speeches by speaker', function () {
            expect(api_methods_spec('getHansard', ['search' => 'opened', 'order' => 'p']))->toBe([
                ApiFixtures::REPRESENTATIVE => [
                    'house' => '1',
                    'name' => ApiFixtures::REPRESENTATIVE_FIRST_NAME.' Exampleton MP',
                    'party' => 'Example Party',
                    'count' => 2,
                    'mindate' => '2026-03',
                    'maxdate' => '2026-04',
                ],
            ]);
        });

        it('gives no speakers when nothing matches', function () {
            expect(api_methods_spec('getHansard', ['search' => 'unspoken', 'order' => 'p']))->toBe([]);
        });

        it('finds and describes', function (string $search, string $description, array $gids) {
            $found = api_methods_spec('getHansard', ['search' => $search]);

            expect([$found['searchdescription'], array_column($found['rows'], 'gid')])->toBe([$description, $gids]);
        })->with(function () {
            $later = ApiFixtures::LATER_DATE.'.1.1';
            $first = ApiFixtures::DATE.'.3.1';

            return [
                'a word' => ['library', "containing the word 'library'", [$later]],
                'two words' => ['library opened', "containing the words 'library' and 'opened'", [$later]],
                'three words' => ['the library opened', "containing the words 'the', 'library', and 'opened'", [$later]],
                'a phrase' => ['"library opened"', 'containing the phrase "library opened"', [$later]],
                'a phrase out of order' => ['"opened library"', 'containing the phrase "opened library"', []],
                'a word and a phrase' => ['the "library opened"', 'containing the word \'the\' and the phrase "library opened"', [$later]],
                'an excluded word' => ['opened -library', "containing the word 'opened' but not the word 'library'", [$first]],
                'the House' => ['opened section:representatives', "containing the word 'opened' in House debates", [$later, $first]],
                'the Senate' => ['opened section:senate', "containing the word 'opened' in Senate debates", []],
                'grouped by day' => ['opened groupby:date', "containing the word 'opened' grouped by day", [$later, $first]],
                'grouped by debate' => ['opened groupby:debates', "containing the word 'opened' grouped by debate/department", [$later, $first]],
                'every speech' => ['opened groupby:speeches', "containing the word 'opened' showing all speeches", [$later, $first]],
            ];
        });

        it('searches one house with getDebates', function (string $type, array $gids) {
            expect(array_column(api_methods_spec('getDebates', ['type' => $type, 'search' => 'library'])['rows'], 'gid'))->toBe($gids);
        })->with([
            'the House' => ['representatives', [ApiFixtures::LATER_DATE.'.1.1']],
            'the Senate' => ['senate', []],
        ]);

        it('finds a person\'s speeches', function () {
            $found = api_methods_spec('getHansard', ['person' => (string) ApiFixtures::REPRESENTATIVE]);

            expect([$found['searchdescription'], count($found['rows'])])->toBe(["by Ren\u{e9}e Exampleton", 2]);
        });

        it('highlights what it found', function (string $search, string $body) {
            expect(api_methods_spec('getHansard', ['search' => $search])['rows'][0]['body'])->toContain($body);
        })->with([
            'a word' => ['library', 'The <span class="hi">library</span> opened.'],
            'a phrase' => ['"library opened"', 'The <span class="hi">library opened</span>.'],
        ]);
    });

    it('says when the index is unavailable', function () {
        expect(api_methods_spec('getHansard', ['search' => 'opened', 'order' => 'p']))->toBe(['error' => 'Hansard search is unavailable']);
    });
});
