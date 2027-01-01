<?php

/**
 * @file
 * The API's member and electorate functions, from the database to what they output. Uses fictional people.
 */

require_once __DIR__.'/../bootstrap.php';
require_once __DIR__.'/../../www/includes/utility.php';
require_once __DIR__.'/../../www/includes/constituencies.php';
require_once __DIR__.'/../../www/includes/postcode.php';
require_once __DIR__.'/../../www/docs/api/api_functions.php';
require_once __DIR__.'/../../www/docs/api/api_getMP.php';
require_once __DIR__.'/../../www/docs/api/api_getMembers.php';
require_once __DIR__.'/../../www/docs/api/api_getSenator.php';
require_once __DIR__.'/../../www/docs/api/api_getConstituencies.php';

use Illuminate\Database\Capsule\Manager as DB;
use OpenAustralia\TWFY\Models\Constituency;
use OpenAustralia\TWFY\Models\Member;
use OpenAustralia\TWFY\Models\Moffice;
use OpenAustralia\TWFY\Models\PersonGuid;

uses(TransactionalTestCase::class);

/**
 * What an API function outputs, as PHP values, and the status it sets.
 *
 * @param  array<string, string>  $query
 *                                        Other query values.
 * @return array{status: int, body: mixed}
 *                                         The status and the output.
 */
function api_member_spec(callable $call, array $query = []): array
{
    $savedGet = $_GET;
    $_GET = ['output' => 'php'] + $query;
    http_response_code(200);
    ob_start();
    try {
        $call();
    } finally {
        $output = ob_get_clean();
        $_GET = $savedGet;
    }

    return ['status' => http_response_code(), 'body' => unserialize($output)];
}

/**
 * The last names in a list the API outputs.
 *
 * @return list<string>
 *                      The names, sorted.
 */
function api_member_spec_names(callable $call): array
{
    $names = array_column(api_member_spec($call)['body'], 'last_name');
    sort($names);

    return $names;
}

/**
 * A term for a fictional person: a sitting Representative for Specvale unless told otherwise.
 *
 * @param  array<string, int|string>  $overrides
 *                                                Columns to change.
 */
function api_member_spec_term(int $id, array $overrides = []): void
{
    Member::forceCreate($overrides + [
        'member_id' => $id,
        'person_id' => $id,
        'house' => 1,
        'title' => '',
        'first_name' => 'Alex',
        'last_name' => 'Specton',
        'constituency' => 'Specvale',
        'party' => 'Example Party',
        'entered_house' => '2022-05-21',
        'left_house' => Member::NO_END_DATE,
        'entered_reason' => 'general_election',
        'left_reason' => 'still_in_office',
    ]);
}

beforeEach(function () {
    global $parties;
    include __DIR__.'/../../www/includes/dbtypes.php';

    // The parser stores names with HTML entities, and the API decodes them.
    api_member_spec_term(97601, ['first_name' => 'Ren&eacute;e']);
    api_member_spec_term(97611, ['person_id' => 97601, 'first_name' => 'Ren&eacute;e', 'entered_house' => '2016-07-02', 'left_house' => '2019-05-18', 'left_reason' => 'general_election']);
    api_member_spec_term(97602, ['last_name' => 'Formerton', 'constituency' => 'Oldvale', 'entered_house' => '2016-07-02', 'left_house' => '2019-05-18', 'left_reason' => 'general_election']);
    api_member_spec_term(97603, ['house' => 2, 'first_name' => 'Sam', 'last_name' => 'Senatorspec', 'constituency' => 'Tasmania']);
    api_member_spec_term(97604, ['last_name' => 'Indepton', 'constituency' => 'Otherspec', 'party' => 'Ind']);
    Moffice::forceCreate(['moffice_id' => 97601, 'dept' => '', 'position' => 'Minister for Specs', 'from_date' => '2025-01-01', 'to_date' => '9999-12-31', 'person' => 97601, 'source' => '']);
    foreach ([97601 => 'rep', 97603 => 'senator'] as $id => $name) {
        PersonGuid::create(['guid' => PersonGuid::PREFIX."$name-replaced", 'person_id' => $id, 'replaced_by' => PersonGuid::PREFIX.$name]);
        PersonGuid::create(['guid' => PersonGuid::PREFIX.$name, 'person_id' => $id]);
    }
    Constituency::forceCreate(['name' => 'Specvale', 'main_name' => true, 'from_date' => '2010-01-01', 'to_date' => '9999-12-31', 'cons_id' => 97601]);
    Constituency::forceCreate(['name' => 'Spec Vale', 'main_name' => false, 'from_date' => '2010-01-01', 'to_date' => '9999-12-31', 'cons_id' => 97601]);
});

describe('api_getMembers()', function () {
    it('lists the sitting members of a house', function () {
        expect(api_member_spec_names(fn () => api_getMembers(1)))->toContain('Indepton', 'Specton')->not->toContain('Formerton');
    });

    it('decodes HTML entities in names', function () {
        $body = api_member_spec(fn () => api_getMembers(1))['body'];

        expect(array_column($body, 'first_name'))->toContain('Renée');
    });

    it('gives each party its full name', function () {
        $body = api_member_spec(fn () => api_getMembers(1))['body'];

        expect(array_column($body, 'party', 'last_name')['Indepton'])->toBe('Independent');
    });
});

describe('a member\'s permanent id', function () {
    it('is the one in use, or null without one', function () {
        $guids = array_column(api_member_spec(fn () => api_getMembers(1))['body'], 'person_guid', 'last_name');

        expect([$guids['Specton'], $guids['Indepton']])->toBe([PersonGuid::PREFIX.'rep', null]);
    });

    it('is read in one query for a whole list', function () {
        DB::enableQueryLog();
        api_member_spec(fn () => api_getMembers(1));
        $queries = array_filter(array_column(DB::getQueryLog(), 'query'), fn (string $query): bool => str_contains($query, 'person_guids'));
        DB::disableQueryLog();
        DB::flushQueryLog();

        expect(count($queries))->toBe(1);
    });
});

describe('api_getMembers_date()', function () {
    it('lists the members on that date', function () {
        expect(api_member_spec_names(fn () => api_getMembers_date(1, '2018-01-01')))->toContain('Formerton');
    });

    describe('with a date it can\'t read', function () {
        it('says the format is invalid', function () {
            expect(api_member_spec(fn () => api_getMembers_date(1, 'not a date'))['body'])->toBe(['error' => 'Invalid date format']);
        });
    });
});

describe('api_getMembers_party()', function () {
    it('finds a party by its full name', function () {
        expect(api_member_spec_names(fn () => api_getMembers_party(1, 'independent')))->toBe(['Indepton']);
    });

    it('finds a party by part of its name', function () {
        expect(api_member_spec_names(fn () => api_getMembers_party(1, 'Example')))->not->toContain('Indepton');
    });
});

describe('api_getMembers_state()', function () {
    it('finds members by electorate', function () {
        expect(api_member_spec_names(fn () => api_getMembers_state(1, 'Otherspec')))->toBe(['Indepton']);
    });

    it('finds senators by state', function () {
        expect(api_member_spec_names(fn () => api_getMembers_state(2, 'Tasman')))->toContain('Senatorspec');
    });
});

describe('api_getMembers_search()', function () {
    it('finds a first name', function () {
        expect(api_member_spec_names(fn () => api_getMembers_search(1, 'Ren&eacute;')))->toContain('Specton');
    });

    it('finds a full name', function () {
        expect(api_member_spec_names(fn () => api_getMembers_search(2, 'Sam Senatorspec')))->toContain('Senatorspec');
    });

    it('finds a senator by state', function () {
        expect(api_member_spec_names(fn () => api_getMembers_search(2, 'Tasman')))->toContain('Senatorspec');
    });

    it('ignores a Representative\'s electorate', function () {
        expect(api_member_spec_names(fn () => api_getMembers_search(1, 'Otherspec')))->not->toContain('Indepton');
    });
});

describe('api_getMP_id()', function () {
    it('gives every term, latest first', function () {
        $body = api_member_spec(fn () => api_getMP_id(97601))['body'];

        expect(array_column($body, 'member_id'))->toBe(['97601', '97611']);
    });

    it('lists their current offices', function () {
        $body = api_member_spec(fn () => api_getMP_id(97601))['body'];

        expect($body[0]['office'][0]['position'])->toBe('Minister for Specs');
    });

    it('gives the full name', function () {
        expect(api_member_spec(fn () => api_getMP_id(97604))['body'][0]['full_name'])->toBe('Alex Indepton');
    });

    describe('for a senator', function () {
        it('answers 404', function () {
            expect(api_member_spec(fn () => api_getMP_id(97603))['status'])->toBe(404);
        });
    });
});

describe('a lookup by permanent id', function () {
    it('finds the person', function (callable $call, string $guid, string $expected) {
        $member = api_member_spec(fn () => $call(PersonGuid::PREFIX.$guid))['body'][0];

        expect([$member['last_name'], $member['person_guid']])->toBe([$expected, PersonGuid::PREFIX.strtok($guid, '-')]);
    })->with([
        'Representative' => ['api_getMP_id', 'rep', 'Specton'],
        'Representative, replaced id' => ['api_getMP_id', 'rep-replaced', 'Specton'],
        'Senator' => ['api_getSenator_id', 'senator', 'Senatorspec'],
        'Senator, replaced id' => ['api_getSenator_id', 'senator-replaced', 'Senatorspec'],
    ]);

    it('gives a 404 for an unknown one', function (callable $call) {
        expect(api_member_spec(fn () => $call(PersonGuid::PREFIX.'unknown')))->toBe(['status' => 404, 'body' => ['error' => 'Unknown person ID']]);
    })->with([
        'Representative' => ['api_getMP_id'],
        'Senator' => ['api_getSenator_id'],
    ]);
});

describe('api_getMP_constituency()', function () {
    it('gives the sitting member', function () {
        expect(api_member_spec(fn () => api_getMP_constituency('Otherspec'))['body']['last_name'])->toBe('Indepton');
    });

    describe('for a seat with no sitting member', function () {
        it('answers 404', function () {
            expect(api_member_spec(fn () => api_getMP_constituency('Oldvale'))['status'])->toBe(404);
        });

        it('gives the last one with always_return', function () {
            $body = api_member_spec(fn () => api_getMP_constituency('Oldvale'), ['always_return' => '1'])['body'];

            expect($body['last_name'])->toBe('Formerton');
        });
    });
});

describe('api_getSenator_id()', function () {
    it('gives their Senate terms', function () {
        expect(api_member_spec(fn () => api_getSenator_id(97603))['body'][0]['full_name'])->toBe('Sam Senatorspec');
    });

    describe('for a Representative', function () {
        it('answers 404', function () {
            expect(api_member_spec(fn () => api_getSenator_id(97604))['status'])->toBe(404);
        });
    });
});

describe('api_getConstituencies()', function () {
    it('lists the current electorates', function () {
        expect(array_column(api_member_spec(fn () => api_getConstituencies())['body'], 'name'))->toContain('Specvale');
    });

    it('leaves out an electorate\'s other names', function () {
        expect(array_column(api_member_spec(fn () => api_getConstituencies())['body'], 'name'))->not->toContain('Spec Vale');
    });

    describe('on a date before it existed', function () {
        it('leaves it out', function () {
            expect(array_column(api_member_spec(fn () => api_getConstituencies_date('2005-01-01'))['body'], 'name'))->not->toContain('Specvale');
        });
    });
});

describe('api_getConstituencies_search()', function () {
    it('gives the main name for another name', function () {
        expect(array_column(api_member_spec(fn () => api_getConstituencies_search('Spec Vale'))['body'], 'name'))->toBe(['Specvale']);
    });
});
