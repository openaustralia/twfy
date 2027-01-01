<?php

/**
 * @file
 * The API's JSON matches what www/docs/api/openapi.json says it is. Uses fictional keys and members.
 */

require_once __DIR__.'/../../../PageRenderingIntegrationTestCase.php';
require_once __DIR__.'/../../Support/ApiServer.php';
require_once __DIR__.'/../../Support/ApiFixtures.php';

use Opis\JsonSchema\Errors\ErrorFormatter;
use Opis\JsonSchema\Validator;

uses(PageRenderingIntegrationTestCase::class);

const OPENAPI_SPEC_FILE = __DIR__.'/../../../../www/docs/api/openapi.json';
const OPENAPI_SPEC_ID = 'https://www.openaustralia.org.au/api/openapi.json';

beforeAll(fn () => ApiFixtures::create());
afterAll(fn () => ApiFixtures::remove());

/**
 * The problems with a method's JSON response, as openapi.json describes a response with its status, or an empty list if there are none.
 *
 * @param  array<string, string>  $query
 *                                        The query variables, without the key.
 * @return list<string>
 *                      What doesn't match, one line for each problem.
 */
function openapi_spec_problems(string $method, array $query = []): array
{
    $document = json_decode(file_get_contents(OPENAPI_SPEC_FILE), true);
    $reply = ApiServer::get("/api/$method", ['key' => ApiFixtures::KEY] + $query);
    $status = (string) $reply['status'];
    $response = $document['paths']["/$method"]['get']['responses'][$status] ?? null;
    if ($response === null) {
        return ["openapi.json describes no $status response"];
    }
    $pointer = '/paths/'.str_replace('/', '~1', "/$method")."/get/responses/$status";
    if (isset($response['$ref'])) {
        $pointer = substr($response['$ref'], 1);
    }
    $pointer .= '/content/text~1javascript/schema';

    $validator = new Validator;
    // Otherwise opis fills in the schemas' default values, changing the data it checks.
    $validator->parser()->setOption('allowDefaults', false);
    $validator->resolver()->registerFile(OPENAPI_SPEC_ID, OPENAPI_SPEC_FILE);
    $result = $validator->validate(json_decode($reply['body']), OPENAPI_SPEC_ID.'#'.$pointer);

    return $result->isValid() ? [] : array_map(fn ($messages) => implode('; ', $messages), array_values((new ErrorFormatter)->format($result->error())));
}

describe('openapi.json', function () {
    it('is an OpenAPI 3.1 document', function () {
        expect(json_decode(file_get_contents(OPENAPI_SPEC_FILE), true)['openapi'])->toBe('3.1.0');
    });

    it('describes every method the API has', function () {
        require_once __DIR__.'/../../../../www/docs/api/api_functions.php';
        $paths = array_map(fn (string $path) => ltrim($path, '/'), array_keys(json_decode(file_get_contents(OPENAPI_SPEC_FILE), true)['paths']));

        expect($paths)->toEqualCanonicalizing(array_keys(api_get_methods()));
    });

    it('lists each method\'s parameters', function (string $method) {
        require_once __DIR__.'/../../../../www/docs/api/api_functions.php';
        $parameters = array_column(json_decode(file_get_contents(OPENAPI_SPEC_FILE), true)['paths']["/$method"]['get']['parameters'], 'name');

        expect(array_values(array_diff(api_get_methods()[$method]['parameters'], $parameters)))->toBe([]);
    })->with(['getDivisions', 'getRepresentative', 'getRepresentatives', 'getSenator', 'getSenators', 'getDebates', 'getHansard']);
});

describe('a JSON response', function () {
    it('matches openapi.json', function (string $method, array $query) {
        expect(openapi_spec_problems($method, $query))->toBe([]);
    })->with([
        'getRepresentatives' => ['getRepresentatives', []],
        'getRepresentatives by postcode' => ['getRepresentatives', ['postcode' => ApiFixtures::POSTCODE]],
        'getRepresentatives with an error' => ['getRepresentatives', ['postcode' => '12']],
        'getRepresentatives with no match' => ['getRepresentatives', ['search' => 'Nosuchname']],
        'getRepresentatives by unknown postcode' => ['getRepresentatives', ['postcode' => '9997']],
        'getRepresentative by id' => ['getRepresentative', ['id' => (string) ApiFixtures::REPRESENTATIVE]],
        'getRepresentative by division' => ['getRepresentative', ['division' => ApiFixtures::DIVISION]],
        'getRepresentative with no parameter' => ['getRepresentative', []],
        'getRepresentative by unknown id' => ['getRepresentative', ['id' => '9819998']],
        'getRepresentative by unknown division' => ['getRepresentative', ['division' => 'Nosuchdivision']],
        'getSenators' => ['getSenators', []],
        'getSenator' => ['getSenator', ['id' => (string) ApiFixtures::SENATOR]],
        'getSenator by unknown id' => ['getSenator', ['id' => '9819998']],
        'getDivisions' => ['getDivisions', []],
        'getDivisions by postcode' => ['getDivisions', ['postcode' => ApiFixtures::POSTCODE]],
        'getDivisions by unknown postcode' => ['getDivisions', ['postcode' => '9997']],
        'getDivisions with no match' => ['getDivisions', ['search' => 'Nosuchdivision']],
        'getDebates by date' => ['getDebates', ['type' => 'representatives', 'date' => ApiFixtures::DATE]],
        'getDebates by gid' => ['getDebates', ['type' => 'representatives', 'gid' => ApiFixtures::DATE.'.3.1']],
        'getDebates with an error' => ['getDebates', ['type' => 'assembly']],
    ]);
});

describe('a search response', function () {
    beforeEach(function () {
        if (! class_exists('XapianWritableDatabase')) {
            $this->markTestSkipped('PHP has no Xapian extension here');
        }
        ApiFixtures::indexSpeeches();
    });

    afterEach(fn () => ApiFixtures::removeIndex());

    it('matches openapi.json', function (string $method, array $query) {
        expect(openapi_spec_problems($method, $query))->toBe([]);
    })->with([
        'getHansard' => ['getHansard', ['search' => 'opened']],
        'getHansard by page' => ['getHansard', ['search' => 'opened', 'page' => '1']],
        'getHansard with no match' => ['getHansard', ['search' => 'unspoken']],
        'getHansard by speaker' => ['getHansard', ['search' => 'opened', 'order' => 'p']],
        'getHansard by speaker, headings only' => ['getHansard', ['search' => 'reading', 'order' => 'p']],
        'getHansard by speaker with no match' => ['getHansard', ['search' => 'unspoken', 'order' => 'p']],
        'getDebates by search' => ['getDebates', ['type' => 'representatives', 'search' => 'opened']],
        'getDebates by person' => ['getDebates', ['type' => 'representatives', 'person' => (string) ApiFixtures::REPRESENTATIVE]],
    ]);
});
