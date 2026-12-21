<?php

/**
 * @file
 * The parliaments and houses a search can be narrowed to.
 */

use OpenAustralia\TWFY\Search\HouseChoices;

describe('HouseChoices', function () {
    describe('offered()', function () {
        it('offers the federal Parliament alone', function () {
            expect(array_column(HouseChoices::offered(false)->parliaments, 'key'))->toBe(['federal']);
        });

        it('offers the loaded states by name', function () {
            expect(array_column(HouseChoices::offered(true)->parliaments, 'key'))->toBe(['federal', 'act', 'nsw', 'nt', 'sa', 'vic', 'wa']);
        });
    });

    describe('majors()', function () {
        it('searches every house without a choice', function () {
            expect(HouseChoices::offered(true)->majors([]))->toBe([1, 101, 901, 201, 202, 501, 401, 402, 301, 302, 701, 702]);
        });

        it('searches the ACT parliament and its chamber filters', function () {
            $choices = HouseChoices::offered(true);
            expect($choices->majors(['act']))->toBe([901]);
            expect($choices->majors(['act-assembly']))->toBe([901]);
        });

        it('does not offer a members-only parliament for debate search', function () {
            expect(HouseChoices::offered(true)->majors(['tas']))->toBe([]);
        });

        it('searches the WA parliament and its chamber filters', function () {
            $choices = HouseChoices::offered(true);
            expect($choices->majors(['wa']))->toBe([701, 702]);
            expect($choices->majors(['wa-assembly']))->toBe([701]);
            expect($choices->majors(['wa-council']))->toBe([702]);
        });

        it('searches a parliament', function () {
            expect(HouseChoices::offered(true)->majors(['nsw']))->toBe([201, 202]);
        });

        it('searches a house', function () {
            expect(HouseChoices::offered(true)->majors(['federal-senate']))->toBe([101]);
        });

        it('searches a parliament and a house', function () {
            expect(HouseChoices::offered(true)->majors(['federal', 'vic-council']))->toBe([1, 101, 302]);
        });

        it('searches no state without them', function () {
            expect(HouseChoices::offered(false)->majors(['nsw']))->toBe([]);
        });
    });

    describe('known()', function () {
        it('ignores a choice not offered', function () {
            expect(HouseChoices::offered(false)->known(['federal-senate', 'nsw', 'atlantis']))->toBe(['federal-senate']);
        });
    });

    describe('house()', function () {
        it('finds an offered house', function () {
            expect(HouseChoices::offered(true)->house(202)->major)->toBe(202);
        });

        it('finds no house not offered', function () {
            expect(HouseChoices::offered(false)->house(201))->toBeNull();
        });
    });

    describe('parliamentOf()', function () {
        it('finds the house\'s parliament', function () {
            expect(HouseChoices::offered(true)->parliamentOf(301)['key'])->toBe('vic');
        });

        it('finds none for a house not offered', function () {
            expect(HouseChoices::offered(false)->parliamentOf(301))->toBeNull();
        });
    });
});
