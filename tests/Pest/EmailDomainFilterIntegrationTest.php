<?php

/**
 * @file
 * Filtering users and alerts by what UserCheck said about their email domain, and labelling them. Uses fictional
 * people and domains.
 */

require_once __DIR__ . '/../bootstrap.php';
require_once __DIR__ . '/Support/AlertFixtures.php';
require_once __DIR__ . '/Support/UserCheckFixtures.php';

use OpenAustralia\TWFY\EmailDomains\DomainFilter;
use OpenAustralia\TWFY\Models\Alert as AlertModel;
use OpenAustralia\TWFY\Models\User as UserModel;

uses(TransactionalTestCase::class);

/**
 * The emails of the users a filter lets through.
 *
 * @return list<string>
 *   In alphabetical order.
 */
function filtered_user_emails(string $filter): array {
    return DomainFilter::apply(UserModel::query(), $filter)->orderBy('email')->pluck('email')->all();
}

beforeEach(function () {
    foreach (['one@disposable.test', 'two@relay.test', 'three@nomailbox.test', 'four@spam.test', 'five@clean.test', 'six@never.test', 'seven@failed.test'] as $email) {
        UserModel::create(['firstname' => 'Fay', 'lastname' => 'Filterspec', 'email' => $email, 'password' => 'stored-hash']);
    }
    UserCheckFixtures::row('disposable.test', disposable: true, daysAgo: 90);
    UserCheckFixtures::row('relay.test', flags: ['relay_domain' => true]);
    UserCheckFixtures::row('nomailbox.test', flags: ['mx' => false]);
    UserCheckFixtures::row('spam.test', flags: ['spam' => true]);
    UserCheckFixtures::row('clean.test');
    UserCheckFixtures::row('failed.test', 'failed');
});

describe('DomainFilter::apply()', function () {
    it('keeps only disposable domains, however old the result', function () {
        expect(filtered_user_emails('disposable'))->toBe(['one@disposable.test']);
    });

    it('keeps only relay domains', function () {
        expect(filtered_user_emails('relay'))->toBe(['two@relay.test']);
    });

    it('keeps only domains with no mailbox', function () {
        expect(filtered_user_emails('no-mailbox'))->toBe(['three@nomailbox.test']);
    });

    it('keeps only domains flagged as spam', function () {
        expect(filtered_user_emails('spam'))->toBe(['four@spam.test']);
    });

    it('keeps domains with no successful check', function () {
        expect(filtered_user_emails('unchecked'))->toBe(['seven@failed.test', 'six@never.test']);
    });

    it('changes nothing for an empty filter', function () {
        expect(count(filtered_user_emails('')))->toBe(7);
    });

    it('changes nothing for a filter it does not know', function () {
        expect(count(filtered_user_emails('bogus')))->toBe(7);
    });

    it('goes by the newest result for a domain', function () {
        UserCheckFixtures::row('disposable.test', disposable: false, daysAgo: 1);
        expect(filtered_user_emails('disposable'))->toBe([]);
    });

    it('is not fooled by a failed attempt after a result', function () {
        UserCheckFixtures::row('disposable.test', 'failed', daysAgo: 0);
        expect(filtered_user_emails('disposable'))->toBe(['one@disposable.test']);
    });

    it('matches an address in other letters', function () {
        UserModel::create(['firstname' => 'Gus', 'lastname' => 'Filterspec', 'email' => 'Eight@DISPOSABLE.test', 'password' => 'stored-hash']);
        expect(filtered_user_emails('disposable'))->toBe(['Eight@DISPOSABLE.test', 'one@disposable.test']);
    });

    it('works on alerts too', function () {
        AlertFixtures::alert('nine@disposable.test', 'speaker:1');
        AlertFixtures::alert('ten@clean.test', 'speaker:1');
        expect(DomainFilter::apply(AlertModel::query(), 'disposable')->pluck('email')->all())->toBe(['nine@disposable.test']);
    });
});

describe('DomainFilter::fromQuery()', function () {
    it('gives a filter it knows', function () {
        expect(DomainFilter::fromQuery(['domain' => 'relay']))->toBe('relay');
    });

    it('gives an empty filter for one it does not know', function () {
        expect(DomainFilter::fromQuery(['domain' => 'bogus']))->toBe('');
    });

    it('gives an empty filter when there is none', function () {
        expect(DomainFilter::fromQuery([]))->toBe('');
    });
});

describe('DomainFilter::labels()', function () {
    it('says what UserCheck found for each address', function () {
        UserCheckFixtures::row('both.test', disposable: true, flags: ['spam' => true]);
        $labels = DomainFilter::labels(['A@Disposable.test', 'b@both.test', 'c@clean.test', 'd@never.test', 'e@failed.test']);
        expect($labels)->toBe([
            'a@disposable.test' => 'Disposable',
            'b@both.test' => 'Disposable, flagged as spam',
            'c@clean.test' => '',
            'd@never.test' => 'Not checked',
            'e@failed.test' => 'Not checked',
        ]);
    });
});
