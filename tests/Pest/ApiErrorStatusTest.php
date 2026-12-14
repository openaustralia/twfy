<?php

/**
 * @file
 */

require_once __DIR__ . '/../PageRenderingIntegrationTestCase.php';
require_once __DIR__ . '/../../www/docs/api/api_functions.php';
require_once __DIR__ . '/../../www/docs/api/api_getDebates.php';
require_once __DIR__ . '/../../www/includes/postcode.php';
require_once __DIR__ . '/../../www/docs/api/api_getConstituency.php';

uses(PageRenderingIntegrationTestCase::class);

function api_error_spec(callable $call, string $output = 'js'): array {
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

function api_error_spec_postcode(string $value): void {
    $GLOBALS['last_postcode'] = '2000';
    $GLOBALS['last_postcode_value'] = $value;
    api_getconstituency_postcode('2000');
}

describe('api_error()', function () {
    it('sends the status', function (callable $call, int $status, string $body) {
        expect(api_error_spec($call))->toBe(['status' => $status, 'body' => $body]);
    })->with([
        'a missing type' => [fn () => api_getDebates_date('x'), 400, '{"error":"You must supply a type"}'],
        'an unknown postcode' => [fn () => api_error_spec_postcode(''), 404, '{"error":"Unknown postcode"}'],
        'a timeout' => [fn () => api_error_spec_postcode('CONNECTION_TIMED_OUT'), 500, '{"error":"Connection timed out"}'],
    ]);

    it('rejects a missing key', function () {
        $page = $this->renderPage(__DIR__ . '/../../www/docs/api/index.php', 'GET', [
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
