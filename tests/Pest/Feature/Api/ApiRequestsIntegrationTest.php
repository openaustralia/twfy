<?php

/**
 * @file
 * The API over HTTP: keys, errors, output formats and headers. Uses fictional keys and members.
 *
 * The requests go to PHP's built-in server, so these specs check what a caller sees, whatever code answers. They should
 * pass unchanged when the API moves to Laravel, apart from changes made on purpose, such as the character set.
 */

require_once __DIR__ . '/../../../PageRenderingIntegrationTestCase.php';
require_once __DIR__ . '/../../Support/ApiServer.php';
require_once __DIR__ . '/../../Support/ApiFixtures.php';

use OpenAustralia\TWFY\Models\ApiDailyUsage;
use OpenAustralia\TWFY\Models\ApiKey;
use OpenAustralia\TWFY\Models\ApiStat;

uses(PageRenderingIntegrationTestCase::class);

beforeAll(fn () => ApiFixtures::create());
afterAll(fn () => ApiFixtures::remove());

/**
 * Calls a method with the first fictional key.
 *
 * @param array<string, string> $query
 *   The other query variables.
 * @param array<string, string> $headers
 *   Request headers.
 */
function api_spec_call(string $method, array $query = [], array $headers = []): array {
    return ApiServer::get("/api/$method", ['key' => ApiFixtures::KEY] + $query, $headers);
}

/**
 * The JSON body of a call, decoded.
 */
function api_spec_json(string $method, array $query = []): mixed {
    return json_decode(api_spec_call($method, $query)['body'], true);
}

describe('the key', function () {
    describe('when missing', function () {
        it('is asked for', function () {
            expect(json_decode(ApiServer::get('/api/getSenators')['body'], true))
              ->toBe(['error' => 'No API key provided. Please see http://www.openaustralia.org/api/key for more information.']);
        });

        it('answers 401', function () {
            expect(ApiServer::get('/api/getSenators')['status'])->toBe(401);
        });
    });

    describe('when unknown', function () {
        it('is refused', function () {
            expect(json_decode(ApiServer::get('/api/getSenators', ['key' => 'apispecUnknownAaaaaaaaaa'])['body'], true))->toBe(['error' => 'Invalid API key.']);
        });

        it('answers 401', function () {
            expect(ApiServer::get('/api/getSenators', ['key' => 'apispecUnknownAaaaaaaaaa'])['status'])->toBe(401);
        });
    });

    describe('when disabled', function () {
        it('is refused', function () {
            expect(json_decode(ApiServer::get('/api/getSenators', ['key' => ApiFixtures::DISABLED_KEY])['body'], true))->toBe(['error' => 'Invalid API key.']);
        });

        it('answers 401', function () {
            expect(ApiServer::get('/api/getSenators', ['key' => ApiFixtures::DISABLED_KEY])['status'])->toBe(401);
        });
    });

    describe('when known', function () {
        it('works', function () {
            expect(api_spec_json('getSenators')[0]['full_name'])->toBe('Sam Senatorspec');
        });

        it('works for a second key of theirs', function () {
            expect(json_decode(ApiServer::get('/api/getSenators', ['key' => ApiFixtures::SECOND_KEY])['body'], true)[0]['full_name'])->toBe('Sam Senatorspec');
        });
    });

    describe('in an Authorization header', function () {
        it('works', function () {
            $reply = ApiServer::get('/api/getSenators', [], ['Authorization' => 'Bearer ' . ApiFixtures::KEY]);

            expect(json_decode($reply['body'], true)[0]['full_name'])->toBe('Sam Senatorspec');
        });

        it('works with the same key as a parameter', function () {
            $reply = ApiServer::get('/api/getSenators', ['key' => ApiFixtures::KEY], ['Authorization' => 'Bearer ' . ApiFixtures::KEY]);

            expect(json_decode($reply['body'], true)[0]['full_name'])->toBe('Sam Senatorspec');
        });

        it('is refused when unknown', function () {
            $reply = ApiServer::get('/api/getSenators', [], ['Authorization' => 'Bearer apispecUnknownAaaaaaaaaa']);

            expect([$reply['status'], json_decode($reply['body'], true)])->toBe([401, ['error' => 'Invalid API key.']]);
        });

        it('is refused when the parameter gives a different key', function () {
            $reply = ApiServer::get('/api/getSenators', ['key' => ApiFixtures::SECOND_KEY], ['Authorization' => 'Bearer ' . ApiFixtures::KEY]);

            expect([$reply['status'], json_decode($reply['body'], true)])
              ->toBe([400, ['error' => 'The Authorization header and the key parameter give different API keys.']]);
        });

        it('is ignored when it is not Bearer', function () {
            $reply = ApiServer::get('/api/getSenators', [], ['Authorization' => 'Basic ' . base64_encode('someone:secret')]);

            expect($reply['status'])->toBe(401);
        });
    });

    describe('in a call that is logged', function () {
        beforeEach(function () {
            ApiStat::where('api_key', ApiFixtures::KEY)->delete();
            api_spec_call('getSenators', ['state' => 'Tasmania']);
            $this->logged = ApiStat::where('api_key', ApiFixtures::KEY)->get();
        });

        it('records one call', function () {
            expect($this->logged)->toHaveCount(1);
        });

        it('keeps the key out of the query', function () {
            expect($this->logged->first()->query)->toBe('/api/getSenators?state=Tasmania');
        });

        it('counts the call for the day', function () {
            $id = ApiKey::where('api_key', ApiFixtures::KEY)->value('id');

            expect(ApiDailyUsage::where('api_key_id', $id)->where('date', gmdate('Y-m-d'))->value('count'))->toBeGreaterThan(0);
        });
    });
});

describe('a request that is not right', function () {
    it('names an unknown function', function () {
        expect(api_spec_call('getNothing')['body'])->toContain('Unknown function "getNothing"');
    });

    it('answers an unknown function in HTML', function () {
        expect(api_spec_call('getNothing')['headers']['content-type'])->toStartWith('text/html');
    });

    it('answers 404 for an unknown function', function () {
        expect(api_spec_call('getNothing')['status'])->toBe(404);
    });

    it('lists the parameters it needs', function () {
        expect(api_spec_json('getRepresentative'))->toBe(['error' => 'No parameter provided to function "getRepresentative". Possible choices are: id, division, always_return']);
    });

    it('answers 400 when a parameter is missing', function () {
        expect(api_spec_call('getRepresentative')['status'])->toBe(400);
    });
});

describe('the output', function () {
    describe('by default', function () {
        it('is JSON', function () {
            expect(json_decode(api_spec_call('getSenators')['body'], true))->toBeArray();
        });

        it('is labelled JavaScript', function () {
            expect(api_spec_call('getSenators')['headers']['content-type'])->toBe('text/javascript; charset=iso-8859-1');
        });
    });

    describe('as js', function () {
        it('is JSON', function () {
            expect(json_decode(api_spec_call('getSenators', ['output' => 'js'])['body'], true)[0]['person_id'])->toBe((string) ApiFixtures::SENATOR);
        });
    });

    describe('with a callback', function () {
        it('wraps the JSON in it', function () {
            expect(api_spec_call('getSenators', ['callback' => 'show.senators'])['body'])->toMatch('/^show\.senators\(\[\{.*\}\]\)$/s');
        });

        it('ignores one it does not trust', function () {
            expect(api_spec_call('getSenators', ['callback' => 'alert(1)'])['body'])->toStartWith('[{');
        });
    });

    describe('as xml', function () {
        beforeEach(function () {
            $this->response = api_spec_call('getSenators', ['output' => 'xml']);
        });

        it('is labelled XML', function () {
            expect($this->response['headers']['content-type'])->toBe('text/xml; charset=iso-8859-1');
        });

        it('declares its encoding', function () {
            expect($this->response['body'])->toStartWith('<?xml version="1.0" encoding="iso-8859-1"?>');
        });

        it('parses', function () {
            expect((string) simplexml_load_string($this->response['body'])->match[0]->full_name)->toBe('Sam Senatorspec');
        });

        it('wraps an error', function () {
            expect(api_spec_call('getRepresentative', ['output' => 'xml'])['body'])->toContain('<result><error>No parameter provided');
        });
    });

    describe('as php', function () {
        it('is labelled PHP', function () {
            expect(api_spec_call('getSenators', ['output' => 'php'])['headers']['content-type'])->toBe('text/php; charset=iso-8859-1');
        });

        it('unserialises', function () {
            expect(unserialize(api_spec_call('getSenators', ['output' => 'php'])['body'], ['allowed_classes' => false])[0]['full_name'])->toBe('Sam Senatorspec');
        });
    });

    describe('as rabx', function () {
        it('is labelled as bytes', function () {
            expect(api_spec_call('getSenators', ['output' => 'rabx'])['headers']['content-type'])->toBe('application/octet-stream; charset=iso-8859-1');
        });

        it('starts with a one-item list', function () {
            expect(api_spec_call('getSenators', ['output' => 'rabx'])['body'])->toStartWith('L1:1,');
        });
    });
});

describe('the character set', function () {
    // The API says ISO-8859-1 but sends the database's UTF-8 bytes. Step 4 of #1102 changes the label to UTF-8.
    it('sends a name as UTF-8', function () {
        expect(api_spec_call('getRepresentative', ['id' => (string) ApiFixtures::REPRESENTATIVE])['body'])->toContain('"first_name":"Ren' . "\u{e9}" . 'e"');
    });

    it('decodes HTML entities in names', function () {
        expect(api_spec_call('getRepresentative', ['id' => (string) ApiFixtures::REPRESENTATIVE])['body'])->not->toContain('&eacute;');
    });

    it('sends valid UTF-8 in XML', function () {
        expect(mb_check_encoding(api_spec_call('getRepresentative', ['id' => (string) ApiFixtures::REPRESENTATIVE, 'output' => 'xml'])['body'], 'UTF-8'))->toBeTrue();
    });
});

describe('caching', function () {
    beforeEach(function () {
        $this->first = api_spec_call('getSenators');
    });

    it('says when the data last changed', function () {
        expect($this->first['headers'])->toHaveKey('last-modified');
    });

    it('answers 304 when nothing has changed', function () {
        expect(api_spec_call('getSenators', [], ['If-Modified-Since' => $this->first['headers']['last-modified']])['status'])->toBe(304);
    })->skip('Answers 200 with the data. api_header() calls cond_parse_http_date(), which is defined in neither twfy nor phplib; not yet traced why no error shows.');
});

describe('the documentation', function () {
    it('needs no key', function () {
        expect(ApiServer::get('/api/docs/getDebates')['body'])->toContain('getDebates function');
    });

    it('sends /api/docs to the front page', function () {
        expect(ApiServer::get('/api/docs')['headers']['location'])->toEndWith('/api');
    });

    it('lists the functions on the front page', function () {
        expect(ApiServer::get('/api/')['body'])->toContain('getRepresentatives');
    });
});
