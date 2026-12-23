<?php

/**
 * @file
 * The old photo status address, which now sends visitors to the admin page.
 */

require_once __DIR__ . '/../../../PageRenderingIntegrationTestCase.php';

uses(PageRenderingIntegrationTestCase::class);

describe('/images/mps/photo-status.php', function () {
    it('answers 301', function () {
        expect($this->renderPage(__DIR__ . '/../../../../www/docs/images/mps/photo-status.php')['status'])->toBe(301);
    });

    it('draws nothing', function () {
        expect($this->renderPage(__DIR__ . '/../../../../www/docs/images/mps/photo-status.php')['output'])->toBe('');
    });
});
