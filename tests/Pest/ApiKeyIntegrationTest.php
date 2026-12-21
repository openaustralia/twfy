<?php

/**
 * @file
 * API keys: making them, and whether the API takes one. Uses fictional keys.
 */

require_once __DIR__ . '/../bootstrap.php';
require_once __DIR__ . '/../../www/docs/api/api_functions.php';
require_once __DIR__ . '/../../www/includes/utility.php';

use OpenAustralia\TWFY\Models\ApiKey;

uses(TransactionalTestCase::class);

/**
 * A key as the old /api/key page made them: no name and no expiry.
 */
function apikey_spec_key(string $key, array $changes = []): ApiKey {
    return ApiKey::create($changes + [
        'user_id' => 1,
        'api_key' => $key,
        'commercial' => 0,
        'created' => '2020-03-04 05:06:07',
        'reason' => 'Test',
    ])->refresh();
}

describe('api_key_problem()', function () {
    it('takes an old key with no expiry', function () {
        apikey_spec_key('apikeyspecOLDaaaaaaaaaaa');

        expect(api_key_problem('apikeyspecOLDaaaaaaaaaaa'))->toBeNull();
    });

    it('takes a key before its expiry', function () {
        ApiKey::issue(1, 'Test', false, 'Test', 30)->update(['api_key' => 'apikeyspecNEWaaaaaaaaaaa']);

        expect(api_key_problem('apikeyspecNEWaaaaaaaaaaa'))->toBeNull();
    });

    it('refuses a key it does not know', function () {
        expect(api_key_problem('apikeyspecUNKNOWNaaaaaaa'))->toBe('Invalid API key.');
    });

    it('says when a key has expired', function () {
        apikey_spec_key('apikeyspecEXPIREDaaaaaaa', ['expires_at' => '2021-01-02 03:04:05']);

        expect(api_key_problem('apikeyspecEXPIREDaaaaaaa'))->toBe('API key expired.');
    });

    it('says when a key was deleted', function () {
        apikey_spec_key('apikeyspecDELETEDaaaaaaa')->softDelete();

        expect(api_key_problem('apikeyspecDELETEDaaaaaaa'))->toBe('API key deleted.');
    });

    it('says deleted before expired', function () {
        apikey_spec_key('apikeyspecBOTHaaaaaaaaaa', ['expires_at' => '2021-01-02 03:04:05'])->softDelete();

        expect(api_key_problem('apikeyspecBOTHaaaaaaaaaa'))->toBe('API key deleted.');
    });
});

describe('ApiKey::issue()', function () {
    it('refuses an expiry it does not offer', function () {
        ApiKey::issue(1, 'Test', false, 'Test', 10);
    })->throws(InvalidArgumentException::class);

    it('expires the key in the future', function () {
        expect(ApiKey::issue(1, 'Test', false, 'Test', 30)->isExpired())->toBeFalse();
    });

    it('gives the expiry in the site\'s time zone', function () {
        expect(ApiKey::issue(1, 'Test', false, 'Test', 30)->expiry()->getTimezone()->getName())->toBe(date_default_timezone_get());
    });
});

describe('ApiKey::newKey()', function () {
    it('makes 24 letters and digits', function () {
        expect(ApiKey::newKey())->toMatch('/^[A-Za-z0-9]{24}$/');
    });

    it('leaves out characters easily mixed up', function () {
        expect(implode('', array_map(fn () => ApiKey::newKey(), range(1, 50))))->not->toMatch('/[O01Il]/');
    });
});

describe('ApiKey::softDelete()', function () {
    it('leaves the key out of notDeleted()', function () {
        apikey_spec_key('apikeyspecGONEaaaaaaaaaa')->softDelete();

        expect(ApiKey::notDeleted()->where('api_key', 'apikeyspecGONEaaaaaaaaaa')->exists())->toBeFalse();
    });
});
