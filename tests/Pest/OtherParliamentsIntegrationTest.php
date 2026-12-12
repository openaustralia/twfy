<?php

/**
 * @file
 * The links from a profile to the same person's profiles in other parliaments. Uses a fictional person.
 */

require_once __DIR__ . '/../bootstrap.php';
require_once __DIR__ . '/../../www/includes/utility.php';
require_once __DIR__ . '/Support/MemberFixtures.php';

use OpenAustralia\TWFY\Enums\State;
use OpenAustralia\TWFY\Features\UserFeatures;
use OpenAustralia\TWFY\Parliament\OtherParliaments;
use OpenAustralia\TWFY\Parliament\Person;

uses(TransactionalTestCase::class);

/**
 * The links for the fictional person, as seen from one parliament.
 *
 * @return list<array{url: string, text: string, source: string|null}>
 */
function other_parliaments_links(?State $state): array {
    return OtherParliaments::for(Person::find(97601)->inParliament($state), $state);
}

beforeEach(function () {
    MemberFixtures::term(97601);
    MemberFixtures::term(3976011, ['person_id' => 97601, 'house' => 3, 'constituency' => 'Testville']);
});

describe('OtherParliaments::for()', function () {
    describe('with the State parliaments feature on', function () {
        beforeEach(function () {
            UserFeatures::setSite(UserFeatures::STATE_PARLIAMENTS, true);
        });

        it('links a federal profile to the NSW one', function () {
            expect(other_parliaments_links(null))->toBe([[
                'url' => '/states/nsw/members/97601',
                'text' => 'Robin Example in the New South Wales Parliament',
                'source' => null,
            ]
]);
        });

        it('links an NSW profile to the federal one', function () {
            expect(other_parliaments_links(State::NewSouthWales)[0]['text'])->toBe('Robin Example in the Australian Parliament');
        });

        it('links to the person\'s own federal profile', function () {
            expect(other_parliaments_links(State::NewSouthWales)[0]['url'])->toBe(Person::find(97601)->inParliament(null)->latest()->profile_url);
        });

        it('has no links for someone who sat in one parliament', function () {
            MemberFixtures::term(97602, ['first_name' => 'Alex']);

            expect(OtherParliaments::for(Person::find(97602), null))->toBe([]);
        });
    });

    describe('with the State parliaments feature off', function () {
        it('leaves the NSW profile off a federal page', function () {
            expect(other_parliaments_links(null))->toBe([]);
        });

        it('still links an NSW page to the federal profile', function () {
            expect(other_parliaments_links(State::NewSouthWales))->toHaveCount(1);
        });
    });
});
