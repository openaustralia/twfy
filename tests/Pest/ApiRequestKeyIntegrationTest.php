<?php

/**
 * @file
 * Where the API reads a request's key from. Uses fictional keys.
 */

require_once __DIR__ . '/../bootstrap.php';
require_once __DIR__ . '/../../www/docs/api/api_functions.php';
require_once __DIR__ . '/../../www/includes/utility.php';

describe('api_request_key()', function () {
    beforeEach(function () {
        $this->saved = [$_SERVER, $_GET];
        unset($_SERVER['HTTP_AUTHORIZATION'], $_SERVER['REDIRECT_HTTP_AUTHORIZATION']);
        $_GET = [];
    });

    afterEach(function () {
        [$_SERVER, $_GET] = $this->saved;
    });

    it('reads a Bearer header', function () {
        $_SERVER['HTTP_AUTHORIZATION'] = 'Bearer apikeyspecHDRaaaaaaaaaaa';

        expect(api_request_key())->toBe('apikeyspecHDRaaaaaaaaaaa');
    });

    it('reads the header Apache renamed', function () {
        $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] = 'bearer apikeyspecHDRaaaaaaaaaaa';

        expect(api_request_key())->toBe('apikeyspecHDRaaaaaaaaaaa');
    });

    it('reads the key parameter', function () {
        $_GET['key'] = 'apikeyspecGETaaaaaaaaaaa';

        expect(api_request_key())->toBe('apikeyspecGETaaaaaaaaaaa');
    });

    it('takes the same key in both', function () {
        $_SERVER['HTTP_AUTHORIZATION'] = 'Bearer apikeyspecHDRaaaaaaaaaaa';
        $_GET['key'] = 'apikeyspecHDRaaaaaaaaaaa';

        expect(api_request_key())->toBe('apikeyspecHDRaaaaaaaaaaa');
    });

    it('rejects different keys in each', function () {
        $_SERVER['HTTP_AUTHORIZATION'] = 'Bearer apikeyspecHDRaaaaaaaaaaa';
        $_GET['key'] = 'apikeyspecGETaaaaaaaaaaa';

        expect(fn () => api_request_key())->toThrow(UnexpectedValueException::class);
    });

    it('ignores another scheme', function () {
        $_SERVER['HTTP_AUTHORIZATION'] = 'Basic YWJjOmRlZg==';

        expect(api_request_key())->toBeNull();
    });

    it('is null without a key', function () {
        expect(api_request_key())->toBeNull();
    });
});
