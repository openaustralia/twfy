<?php

/**
 * @file
 * Old links to a Representative's RSS feed by postcode, at /rss/?pc=, through Laravel's routes. Uses fictional members
 * and postcodes.
 */

require_once __DIR__ . '/../../../bootstrap.php';
require_once __DIR__ . '/../../../../www/includes/utility.php';
require_once __DIR__ . '/../../Support/MemberFixtures.php';
require_once __DIR__ . '/../../Support/MemberPageStubs.php';

use OpenAustralia\TWFY\Models\PostcodeLookup;

uses(TransactionalTestCase::class);

/**
 * Where an address sends the visitor, without the scheme and host.
 */
function mp_rss_location(string $address): string {
    return (string) preg_replace('#^https?://[^/]*#', '', (string) MemberPageStubs::get($address)->headers->get('Location'));
}

beforeEach(function () {
    MemberPageStubs::bind();
    MemberFixtures::term(97701);
    PostcodeLookup::create(['postcode' => '9980', 'name' => 'Test Ville']);
    PostcodeLookup::create(['postcode' => '9981', 'name' => 'Test Ville']);
    PostcodeLookup::create(['postcode' => '9981', 'name' => 'Other Ville']);
});

afterEach(function () {
    MemberPageStubs::restoreVisitor();
    laravel_spec_new_request();
});

describe('GET /rss/', function () {
    describe('with a postcode in one electorate', function () {
        it('goes to its Representative\'s feed', function () {
            expect(mp_rss_location('/rss/?pc=9980'))->toBe('/rss/mp/97701.rdf');
        });

        it('keeps the electorate in a cookie', function () {
            $cookie = MemberPageStubs::get('/rss/?pc=9980')->headers->getCookies()[0];
            expect([$cookie->getName(), $cookie->getValue()])->toBe([CONSTITUENCY_COOKIE, 'Test Ville']);
        });
    });

    describe('with a postcode in several electorates', function () {
        it('goes to the member lookup', function () {
            expect(mp_rss_location('/rss/?pc=9981'))->toBe('/mp/?pc=9981');
        });
    });

    describe('with an unknown postcode', function () {
        it('goes to the member lookup', function () {
            expect(mp_rss_location('/rss/?pc=9989'))->toBe('/mp/?pc=9989');
        });
    });

    describe('as /rss/index.php', function () {
        it('redirects the same way', function () {
            expect(mp_rss_location('/rss/index.php?pc=9980'))->toBe('/rss/mp/97701.rdf');
        });
    });

    describe('without a postcode', function () {
        it('answers 404', function () {
            expect(MemberPageStubs::get('/rss/')->getStatusCode())->toBe(404);
        });
    });
});
