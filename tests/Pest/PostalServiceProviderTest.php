<?php

/**
 * @file
 * PostalServiceProvider's binding for the webhook handler.
 */

require_once __DIR__ . '/../bootstrap.php';

use OpenAustralia\TWFY\PostalWebhook;

describe('PostalServiceProvider', function () {
    it('builds a PostalWebhook', function () {
        expect(twfy_laravel()->make(PostalWebhook::class))->toBeInstanceOf(PostalWebhook::class);
    });
});
