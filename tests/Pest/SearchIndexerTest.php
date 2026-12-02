<?php

/**
 * @file
 * The search indexer must not index state parliaments until search can show them.
 */

describe('search/index.pl', function () {
    it('leaves out the state houses', function () {
        expect(file_get_contents(__DIR__ . '/../../search/index.pl'))->toContain('and hansard.major < 200');
    });
});
