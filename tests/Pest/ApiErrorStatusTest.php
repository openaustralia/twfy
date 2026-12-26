<?php

/**
 * @file
 */

require_once __DIR__.'/../PageRenderingIntegrationTestCase.php';
require_once __DIR__.'/../../www/includes/utility.php';
require_once __DIR__.'/../../www/includes/lib_filter.php';
require_once __DIR__.'/../../www/includes/easyparliament/page.php';
require_once __DIR__.'/../../www/includes/easyparliament/hansardlist.php';
require_once __DIR__.'/../../www/docs/api/api_functions.php';
require_once __DIR__.'/../../www/docs/api/api_getDebates.php';
require_once __DIR__.'/../../www/includes/postcode.php';
require_once __DIR__.'/../../www/docs/api/api_getConstituency.php';

use OpenAustralia\TWFY\Models\ApiDailyUsage;
use OpenAustralia\TWFY\Models\ApiKey;
use OpenAustralia\TWFY\Models\ApiStat;

uses(PageRenderingIntegrationTestCase::class);

function api_error_spec(callable $call, string $output = 'js'): array
{
    $savedGet = $_GET;
    $savedPostcode = [$GLOBALS['last_postcode'] ?? null, $GLOBALS['last_postcode_value'] ?? null];
    $_GET = ['output' => $output];
    http_response_code(200);
    ob_start();
    try {
        $call();
    } finally {
        $body = ob_get_clean();
        $_GET = $savedGet;
        [$GLOBALS['last_postcode'], $GLOBALS['last_postcode_value']] = $savedPostcode;
        $status = http_response_code() ?: 200;
        http_response_code(200);
    }

    return ['status' => $status, 'body' => $body];
}

function api_error_spec_postcode(string $value): void
{
    $GLOBALS['last_postcode'] = '2000';
    $GLOBALS['last_postcode_value'] = $value;
    api_getconstituency_postcode('2000');
}

describe('API requests with a valid key', function () {
    beforeEach(function () {
        $this->key = ApiKey::create([
            'api_key' => bin2hex(random_bytes(12)),
            'user_id' => 1,
            'commercial' => false,
            'created' => '2026-01-01 00:00:00',
            'reason' => 'Test',
        ]);
    });

    afterEach(function () {
        // The page logs each request on a separate database connection.
        ApiStat::where('api_key', $this->key->api_key)->delete();
        ApiDailyUsage::where('api_key_id', $this->key->id)->delete();
        $this->key->delete();
    });

    it('rejects an option on its own', function (array $query) {
        $page = $this->renderPage(__DIR__.'/../../www/docs/api/index.php', 'GET', $query + ['key' => $this->key->api_key]);
        expect([$page['status'], $page['output']])->toBe([400, '{"error":"API call not yet functional"}']);
    })->with([
        'page without a search' => [['method' => 'getHansard', 'page' => '2']],
        'year without a type' => [['method' => 'getDebates', 'year' => '2024']],
        'always_return without a division' => [['method' => 'getRepresentative', 'always_return' => '1']],
    ]);

    it('distinguishes invalid and empty dates', function (string $date, int $status) {
        $page = $this->renderPage(__DIR__.'/../../www/docs/api/index.php', 'GET', [
            'key' => $this->key->api_key,
            'method' => 'getDebates',
            'type' => 'senate',
            'date' => $date,
        ]);
        expect($page['status'])->toBe($status);
    })->with([
        'impossible date' => ['2024-02-31', 400],
        'malformed date' => ['invalid', 400],
        'valid date without debates' => ['1800-01-01', 404],
    ]);
});

describe('api_error()', function () {
    it('sends the status', function (callable $call, int $status, string $body) {
        expect(api_error_spec($call))->toBe(['status' => $status, 'body' => $body]);
    })->with([
        'a missing type' => [fn () => api_getDebates_date('x'), 400, '{"error":"You must supply a type"}'],
        'an unknown postcode' => [fn () => api_error_spec_postcode(''), 404, '{"error":"Unknown postcode"}'],
        'a timeout' => [fn () => api_error_spec_postcode('CONNECTION_TIMED_OUT'), 500, '{"error":"Connection timed out"}'],
    ]);

    it('rejects a missing key', function () {
        $page = $this->renderPage(__DIR__.'/../../www/docs/api/index.php', 'GET', [
            'method' => 'getSenators',
            'output' => 'js',
        ]);
        expect([$page['status'], $page['output']])->toBe([
            401,
            '{"error":"No API key provided. Please see http://www.openaustralia.org/api/key for more information."}',
        ]);
    });

    it('keeps a successful body', function () {
        expect(api_error_spec(fn () => api_output([['name' => 'Warringah']])))->toBe([
            'status' => 200,
            'body' => '[{"name":"Warringah"}]',
        ]);
    });

    it('keeps the other formats', function (string $output, string $needle) {
        expect(api_error_spec(fn () => api_getDebates_date('x'), $output)['body'])->toContain($needle);
    })->with([
        'xml' => ['xml', '<error>You must supply a type</error>'],
        'php' => ['php', 'You must supply a type'],
    ]);
});

describe('Hansard search', function () {
    it('validates search pagination', function (array $query, int $status, int|string $expected) {
        global $PAGE, $filter, $SEARCHENGINE;
        $saved = [$PAGE, $filter, $SEARCHENGINE];
        try {
            $PAGE = new PAGE;
            $filter = new lib_filter;
            $response = api_error_spec(function () use ($query) {
                $_GET += $query;
                api_getHansard_search('housing');
            });
        } finally {
            [$PAGE, $filter, $SEARCHENGINE] = $saved;
        }
        $body = json_decode($response['body'], true, flags: JSON_THROW_ON_ERROR);
        expect([$response['status'], $body['info']['results_per_page'] ?? $body['error']])->toBe([$status, $expected]);
    })->with([
        'integer page size' => [['num' => '5'], 200, 5],
        'default' => [['num' => '0'], 200, 20],
        'maximum' => [['num' => '1001'], 200, 1000],
        'negative size' => [['num' => '-1'], 400, 'num must be a non-negative integer'],
        'zero page' => [['page' => '0'], 400, 'page must be a positive integer'],
        'page past the last offset' => [['num' => '1000', 'page' => '4294969'], 400, 'Page offset is too large'],
    ]);

    it('ignores pages Xapian cannot use', function (array $args, array $expected) {
        global $SEARCHENGINE;
        $saved = $SEARCHENGINE;
        try {
            $SEARCHENGINE = new SEARCHENGINE('housing');
            $info = (new HANSARDLIST)->_get_data_by_search(['s' => 'housing', 'pop' => 1] + $args)['info'];
        } finally {
            $SEARCHENGINE = $saved;
        }
        expect([$info['results_per_page'], $info['page']])->toBe($expected);
    })->with([
        'valid values' => [['num' => '5', 'p' => '3'], [5, '3']],
        'lists' => [['num' => ['1'], 'p' => ['1']], [20, 1]],
        'negatives' => [['num' => '-5', 'p' => '-5'], [20, 1]],
        'fractions' => [['num' => '2.5', 'p' => '1.5'], [20, 1]],
        'past the last offset' => [['num' => '1000', 'p' => '4294969'], [1000, 1]],
    ]);

    it('says when search is switched off', function () {
        expect(search_by_usage('housing')['error'])->toBe('Hansard search is unavailable');
    });

    it('finds a number written with a comma', function () {
        $engine = new SEARCHENGINE('');
        $engine->words = ['1500'];
        $engine->wordchars = 'A-Za-z0-9:';
        $text = 'We built 1,500 homes.';
        expect([$engine->position_of_first_word($text), $engine->highlight($text)])
            ->toBe([9, 'We built <span class="hi">1,500</span> homes.']);
    });

    it('distinguishes no speakers from errors', function (string $error, int $status, string $body) {
        $result = api_error_spec(fn () => _api_getHansard_speaker_counts(['error' => $error]));
        expect($result)->toBe(['status' => $status, 'body' => $body]);
    })->with([
        ['No results', 200, '{}'],
        ['Search failed', 500, '{"error":"Search failed"}'],
    ]);
});
