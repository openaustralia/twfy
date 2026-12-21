<?php

/**
 * @file
 * The domain check that runs when someone joins, signs up for an alert or changes their email address, with the
 * UserCheck API faked. Uses fictional people and domains.
 */

require_once __DIR__ . '/../bootstrap.php';
require_once __DIR__ . '/../../www/includes/utility.php';
require_once __DIR__ . '/Support/AlertFixtures.php';
require_once __DIR__ . '/Support/UserCheckFixtures.php';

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
 * Details for USER::add().
 *
 * @return array<string, mixed>
 *   A fictional person at the given address.
 */
function sign_up_details(string $email): array {
    return [
        'firstname' => 'Sam',
        'lastname' => 'Signupspec',
        'email' => $email,
        'constituency' => 'Leeds',
        'password' => 'a-long-test-password',
        'mp_alert' => false,
    ];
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

describe('USER::add()', function () {
    describe('with a disposable join domain', function () {
        beforeEach(function () {
            Http::fake(['*' => Http::response(UserCheckFixtures::reply(disposable: true))]);
            $this->signedUp = (new USER())->add(sign_up_details('sam.signupspec@throwaway.test'), false);
        });

        it('still signs the person up', function () {
            expect($this->signedUp)->toBeTrue();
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
            expect((new USER())->add(sign_up_details('sam.signupspec@example.test'), false))->toBeTrue();
        });
    });

    describe('when the check fails in an unexpected way', function () {
        it('still signs the person up', function () {
            DomainChecks::useInstead(new class ('k', 'https://api.usercheck.test', 1, 0) extends DomainChecks {

                public function check(string $email, bool $live = true): ?EmailDomainCheck {
                    throw new \RuntimeException('the table is missing');
                }

            });
            expect((new USER())->add(sign_up_details('sam.signupspec@example.test'), false))->toBeTrue();
        });
    });

    describe('without a key', function () {
        it('sends nothing', function () {
            DomainChecks::useInstead(null);
            Http::fake();
            (new USER())->add(sign_up_details('sam.signupspec@example.test'), false);
            Http::assertNothingSent();
        });
    });

    describe('with the feature off', function () {
        it('sends nothing', function () {
            UserCheckFixtures::feature(false);
            Http::fake();
            (new USER())->add(sign_up_details('sam.signupspec@example.test'), false);
            Http::assertNothingSent();
        });
    });
});

describe('ALERT::add()', function () {
    describe('with a disposable alert domain', function () {
        beforeEach(function () {
            Http::fake(['*' => Http::response(UserCheckFixtures::reply(disposable: true))]);
            $this->result = (new ALERT())->add(AlertFixtures::details(['email' => 'alert.signupspec@throwaway.test']));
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
            expect((new ALERT())->add(AlertFixtures::details(['email' => 'alert.signupspec@example.test'])))->toBe(1);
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
            $this->requested = (new EmailChange())->request($this->user, 'pat.new@throwaway.test');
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
