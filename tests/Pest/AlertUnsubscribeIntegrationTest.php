<?php

/**
 * @file
 */

require_once __DIR__ . '/../bootstrap.php';

uses(TransactionalTestCase::class);

defined('DOMAIN') || define('DOMAIN', 'example.org');
defined('WEBPATH') || define('WEBPATH', '/');

describe('ALERT::unsubscribe_url()', function () {
    it('is an https link', function () {
        expect(ALERT::unsubscribe_url(12, 'abc123'))->toStartWith('https://');
    });

    it('carries the alert id and token', function () {
        expect(ALERT::unsubscribe_url(12, 'abc123'))->toContain('alert/unsubscribe/?t=12-abc123');
    });
});
