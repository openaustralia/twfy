<?php

/**
 * @file
 * The domain check that runs when someone joins, signs up for an alert or changes their email address, with the
 * UserCheck API faked. Uses fictional people and domains.
 */

require_once __DIR__.'/../bootstrap.php';
require_once __DIR__.'/../../www/includes/utility.php';
require_once __DIR__.'/Support/AccountRequests.php';
require_once __DIR__.'/Support/AlertFixtures.php';
require_once __DIR__.'/Support/UserCheckFixtures.php';

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use OpenAustralia\TWFY\Account\EmailChange;
use OpenAustralia\TWFY\EmailDomains\DomainChecks;
use OpenAustralia\TWFY\Models\EmailDomainCheck;
use OpenAustralia\TWFY\Models\User as UserModel;

uses(TransactionalTestCase::class);

defined('CONTACTEMAIL') || define('CONTACTEMAIL', 'contact@example.test');
defined('DOMAIN') || define('DOMAIN', 'example.test');
defined('WEBPATH') || define('WEBPATH', '/');

/**
 * Joins as a fictional person at the given address, and says whether they were added.
 */
function sign_up(string $email): bool
{
    AccountRequests::send('POST', '/user/?pg=join', [
        'first_name' => 'Sam',
        'last_name' => 'Signupspec',
        'email' => $email,
        'password' => 'a-long-test-password',
        'password_confirmation' => 'a-long-test-password',
        'news' => '0',
    ], AccountRequests::visitor());

    return UserModel::where('email', $email)->exists();
}

beforeEach(function () {
    UserCheckFixtures::reset();
    UserCheckFixtures::feature();
    DomainChecks::useInstead(UserCheckFixtures::checks());
    $GLOBALS['mail_transport'] = fn (): bool => true;
    $_SERVER['REMOTE_ADDR'] = '203.0.113.7';
});

afterEach(function () {
    DomainChecks::useInstead(null);
    UserCheckFixtures::restore();
    unset($GLOBALS['mail_transport']);
    unset($_SERVER['REMOTE_ADDR']);
    laravel_spec_new_request();
});

describe('joining', function () {
    describe('with a disposable join domain', function () {
        beforeEach(function () {
            Http::fake(['*' => Http::response(UserCheckFixtures::reply(disposable: true))]);
            $this->signedUp = sign_up('sam.signupspec@throwaway.test');
        });

        it('refuses the person', function () {
            expect($this->signedUp)->toBeFalse();
        });

        it('records a domain check for the domain', function () {
            expect(EmailDomainCheck::where('domain', 'throwaway.test')->first()->disposable)->toBeTrue();
        });

        it('sends only the domain', function () {
            Http::assertSent(fn (Request $request) => $request->url() === 'https://api.usercheck.test/domain/throwaway.test');
        });
    });

    describe('when UserCheck is down', function () {
        it('still signs the person up', function () {
            Http::fake(fn () => throw new ConnectionException('timed out'));
            expect(sign_up('sam.signupspec@example.test'))->toBeTrue();
        });
    });

    describe('when the check fails in an unexpected way', function () {
        it('still signs the person up', function () {
            DomainChecks::useInstead(new class('k', 'https://api.usercheck.test', 1, 0) extends DomainChecks
            {
                public function check(string $email, bool $live = true): ?EmailDomainCheck
                {
                    throw new RuntimeException('the table is missing');
                }
            });
            expect(sign_up('sam.signupspec@example.test'))->toBeTrue();
        });
    });

    describe('without a key', function () {
        it('sends nothing', function () {
            DomainChecks::useInstead(null);
            Http::fake();
            sign_up('sam.signupspec@example.test');
            Http::assertNothingSent();
        });
    });

    describe('with the feature off', function () {
        it('sends nothing', function () {
            UserCheckFixtures::feature(false);
            Http::fake();
            sign_up('sam.signupspec@example.test');
            Http::assertNothingSent();
        });
    });
});

describe('ALERT::add()', function () {
    describe('with a disposable alert domain', function () {
        beforeEach(function () {
            Http::fake(['*' => Http::response(UserCheckFixtures::reply(disposable: true))]);
            $this->result = (new ALERT)->add(AlertFixtures::details(['email' => 'alert.signupspec@throwaway.test']));
        });

        it('still adds the alert', function () {
            expect($this->result)->toBe(1);
        });

        it('records a domain check for the domain', function () {
            expect(EmailDomainCheck::where('domain', 'throwaway.test')->first()->disposable)->toBeTrue();
        });

        it('sends only the domain', function () {
            Http::assertSent(fn (Request $request) => $request->url() === 'https://api.usercheck.test/domain/throwaway.test');
        });
    });

    describe('when UserCheck is down', function () {
        it('still adds the alert', function () {
            Http::fake(fn () => throw new ConnectionException('timed out'));
            expect((new ALERT)->add(AlertFixtures::details(['email' => 'alert.signupspec@example.test'])))->toBe(1);
        });
    });
});

describe('EmailChange::request()', function () {
    beforeEach(function () {
        $this->user = UserModel::create([
            'firstname' => 'Pat',
            'lastname' => 'Signupspec',
            'email' => 'pat.signupspec@example.test',
            'password' => 'stored-hash',
            'confirmed' => true,
        ]);
    });

    describe('with a disposable new domain', function () {
        beforeEach(function () {
            Http::fake(['*' => Http::response(UserCheckFixtures::reply(disposable: true))]);
            $this->requested = (new EmailChange)->request($this->user, 'pat.new@throwaway.test');
        });

        it('still starts the change', function () {
            expect($this->requested)->toBeTrue();
        });

        it('records a domain check for the new domain', function () {
            expect(EmailDomainCheck::where('domain', 'throwaway.test')->first()->disposable)->toBeTrue();
        });

        it('does not ask about the old domain', function () {
            Http::assertSentCount(1);
        });
    });
});
