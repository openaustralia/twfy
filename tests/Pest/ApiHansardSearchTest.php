<?php

/**
 * @file
 * Hansard searches through the API with no search index.
 */

require_once __DIR__ . '/../../www/includes/utility.php';
require_once __DIR__ . '/../../www/includes/lib_filter.php';
require_once __DIR__ . '/../../www/includes/easyparliament/page.php';
require_once __DIR__ . '/../../www/includes/easyparliament/hansardlist.php';
require_once __DIR__ . '/../../www/docs/api/api_functions.php';
require_once __DIR__ . '/../../www/docs/api/api_getDebates.php';

/**
 * Capture a real API response, including its status. Warnings corrupt the JSON.
 */
function hansard_api_response(array $query, callable $call): array {
    global $PAGE, $filter, $SEARCHENGINE;
    $saved = [$_GET, $PAGE, $filter, $SEARCHENGINE];
    $_GET = $query + ['output' => 'js'];
    $previousStatus = http_response_code() ?: 200;
    http_response_code(200);
    $PAGE = new PAGE();
    $filter = new lib_filter();
    set_error_handler(static function (int $severity, string $message): never {
        throw new ErrorException($message, 0, $severity);
    }, E_WARNING);
    ob_start();
    try {
        $call();
        return [http_response_code(), (string) ob_get_contents()];
    } finally {
        ob_end_clean();
        restore_error_handler();
        http_response_code($previousStatus);
        [$_GET, $PAGE, $filter, $SEARCHENGINE] = $saved;
    }
}

function hansard_api_search(array $query): array {
    return hansard_api_response($query, static function () use ($query) {
        if (isset($query['type'])) {
            api_getDebates_type($query['type']);
        } elseif (isset($query['search'])) {
            api_getHansard_search($query['search']);
        } else {
            api_getHansard_person($query['person']);
        }
    });
}

describe('Hansard search paging', function () {
    it('uses an integer page size', function (array $query, int $size) {
        [$status, $body] = hansard_api_search($query + ['search' => 'housing']);
        expect([$status, json_decode($body, true, flags: JSON_THROW_ON_ERROR)['info']['results_per_page']])->toBe([200, $size]);
    })->with([
        'House speeches by person' => [['type' => 'representatives', 'search' => '', 'person' => '9810001', 'num' => '5'], 5],
        'Senate search' => [['type' => 'senate', 'num' => '20'], 20],
        'both houses on page two' => [['num' => '100', 'page' => '2'], 100],
        'default' => [[], 20],
        'blank' => [['page' => '', 'num' => ''], 20],
        'zero for getHansard' => [['num' => '0'], 20],
        'zero for getDebates' => [['type' => 'representatives', 'num' => '0'], 20],
        'above the cap' => [['num' => '1001'], 1000],
    ]);

    it('rejects invalid paging', function (array $query) {
        [$status, $body] = hansard_api_search($query + ['search' => 'housing']);
        expect($status)->toBe(400)->and(json_decode($body, true, flags: JSON_THROW_ON_ERROR))->toHaveKey('error');
    })->with([
        'negative size' => [['num' => '-5']],
        'fractional size' => [['num' => '1.5']],
        'text size' => [['num' => 'five']],
        'array size' => [['num' => ['5']]],
        'zero page' => [['page' => '0']],
        'negative page' => [['page' => '-1']],
        'array page' => [['page' => ['2']]],
        'fractional page' => [['page' => '2.5']],
        'oversized offset' => [['page' => '99999999999999999999']],
    ]);
});

describe('Hansard speaker counts', function () {
    it('returns an empty map for no matches', function () {
        $response = hansard_api_response([], fn () => _api_getHansard_speaker_counts(['error' => 'No results']));
        expect($response)->toBe([200, '{}']);
    });

    it('reports a search error', function () {
        $response = hansard_api_response([], fn () => _api_getHansard_speaker_counts(['error' => 'Search failed']));
        expect($response)->toBe([500, '{"error":"Search failed"}']);
    });

    it('reports an unavailable index', function () {
        expect(hansard_api_search(['person' => '9810002', 'order' => 'p']))
          ->toBe([500, '{"error":"Hansard search is unavailable"}']);
    });
});
