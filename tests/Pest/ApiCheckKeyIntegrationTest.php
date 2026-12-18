<?php

/**
 * @file
 * Checking API keys before a call runs.
 */

require_once __DIR__ . '/../bootstrap.php';
require_once __DIR__ . '/../../www/docs/api/api_functions.php';

use OpenAustralia\TWFY\Models\ApiKey;

uses(TransactionalTestCase::class);

describe('api_check_key()', function () {
    beforeEach(function () {
        $this->key = ApiKey::create([
            'user_id' => 1,
            'api_key' => 'testkey991aaaaaaaaaaaaaa',
            'commercial' => 0,
            'created' => '2025-01-01 00:00:00',
            'reason' => 'Test',
        ]);
    });

    it('accepts an enabled key', function () {
        expect(api_check_key($this->key->api_key))->toBeTrue();
    });

    it('rejects a disabled key', function () {
        $this->key->update(['disabled' => '2025-01-02 00:00:00']);

        expect(api_check_key($this->key->api_key))->toBeFalse();
    });

    it('rejects an unknown key', function () {
        expect(api_check_key('testkey991bbbbbbbbbbbbbb'))->toBeFalse();
    });
});
