<?php

/**
 * @file
 * The houses search can find, and the parliament each belongs to.
 */

use OpenAustralia\TWFY\Search\SearchableHouses;

describe('SearchableHouses', function () {
    describe('stateMajors()', function () {
        it('lists the loaded state chambers', function () {
            expect(SearchableHouses::stateMajors())->toContain(201, 202, 301, 302, 401, 402);
        });

        it('leaves out Tasmania while only its members are loaded', function () {
            expect(SearchableHouses::stateMajors())->not->toContain(801, 802);
        });

        it('leaves out the federal houses', function () {
            expect(SearchableHouses::stateMajors())->not->toContain(1, 101);
        });
    });

    describe('parliament()', function () {
        it('names the parliament', function (int $major, string $parliament) {
            expect(SearchableHouses::parliament($major))->toBe($parliament);
        })->with([
            'House of Representatives' => [1, 'federal'],
            'Senate' => [101, 'federal'],
            'NSW Legislative Assembly' => [201, 'nsw'],
            'Victorian Legislative Council' => [302, 'vic'],
            'an unknown house' => [999, 'federal'],
        ]);
    });
});
