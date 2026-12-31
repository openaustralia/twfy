<?php

/**
 * @file
 */

use Sentry\DataCollection\DataCollectionOptions;

require_once __DIR__ . '/../../www/includes/SentryScrubber.php';

describe('sentry_data_collection()', function () {
    // The SDK ignores a key or value it does not know, so check what it resolved.
    beforeEach(fn () => $this->resolved = new DataCollectionOptions(sentry_data_collection()));

    it('keeps user info, for IP addresses', function () {
        expect($this->resolved->shouldCollectUserInfo())->toBeTrue();
    });

    it('collects no cookies', function () {
        expect($this->resolved->getCookies()->getMode())->toBe('off');
    });

    it('collects no HTTP bodies', function () {
        expect($this->resolved->getHttpBodies())->toBe([]);
    });

    it('collects no database query data', function () {
        expect($this->resolved->shouldCollectDatabaseQueryData())->toBeFalse();
    });

    it('collects no queue data', function () {
        expect($this->resolved->shouldCollectQueues())->toBeFalse();
    });

    it('collects no generative AI data', function () {
        expect($this->resolved->getGenAi())->toBe(['inputs' => false, 'outputs' => false]);
    });

    it('collects no function arguments', function () {
        expect($this->resolved->getStackFrameVariables()->getMode())->toBe('off');
    });
});
