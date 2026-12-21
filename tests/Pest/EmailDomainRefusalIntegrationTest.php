<?php

/**
 * @file
 * The sign-up gate: which domains are refused, and that it fails open. UserCheck is faked and the people and
 * domains are fictional.
 */

require_once __DIR__ . '/../bootstrap.php';
require_once __DIR__ . '/Support/UserCheckFixtures.php';

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use OpenAustralia\TWFY\EmailDomains\DomainChecks;
use OpenAustralia\TWFY\Http\Requests\UpdateAccountRequest;
use OpenAustralia\TWFY\Models\User as UserModel;

uses(TransactionalTestCase::class);

beforeEach(function () {
    UserCheckFixtures::reset();
    $this->checks = UserCheckFixtures::checks();
});

afterEach(fn () => UserCheckFixtures::restore());

describe('DomainChecks::refusal()', function () {
    describe('with a disposable domain', function () {
        beforeEach(function () {
            Http::fake(['*' => Http::response(UserCheckFixtures::reply(disposable: true))]);
        });

        it('refuses it', function () {
            expect($this->checks->refusal('sam@throwaway.test'))->toBe(DomainChecks::DISPOSABLE_MESSAGE);
        });
    });

    describe('with a domain that has no mailbox', function () {
        beforeEach(function () {
            Http::fake(['*' => Http::response(UserCheckFixtures::reply(mx: false))]);
        });

        it('refuses it', function () {
            expect($this->checks->refusal('sam@gmial.test'))->toBe(DomainChecks::NO_MAILBOX_MESSAGE);
        });
    });

    describe('with a relay domain flagged as spam', function () {
        beforeEach(function () {
            Http::fake(['*' => Http::response(UserCheckFixtures::reply(relay: true, spam: true))]);
        });

        it('lets it through', function () {
            expect($this->checks->refusal('sam@forwarder.test'))->toBeNull();
        });
    });

    describe('with a clean domain', function () {
        beforeEach(function () {
            Http::fake(['*' => Http::response(UserCheckFixtures::reply())]);
        });

        it('lets it through', function () {
            expect($this->checks->refusal('sam@example.test'))->toBeNull();
        });
    });

    describe('with a recent disposable result', function () {
        beforeEach(function () {
            Http::fake();
            UserCheckFixtures::row('throwaway.test', disposable: true);
        });

        it('refuses it without asking again', function () {
            $this->checks->refusal('sam@throwaway.test');
            Http::assertNothingSent();
        });
    });

    describe('when the lookup fails with a stale disposable result', function () {
        beforeEach(function () {
            Http::fake(['*' => Http::response('', 500)]);
            UserCheckFixtures::row('throwaway.test', daysAgo: 90, disposable: true);
        });

        it('refuses it on the stale result', function () {
            expect($this->checks->refusal('sam@throwaway.test'))->toBe(DomainChecks::DISPOSABLE_MESSAGE);
        });
    });

    describe('when the lookup fails with no result', function () {
        beforeEach(function () {
            Http::fake(['*' => Http::response('', 500)]);
        });

        it('lets it through', function () {
            expect($this->checks->refusal('sam@unknown.test'))->toBeNull();
        });
    });

    describe('when the connection fails with no result', function () {
        beforeEach(function () {
            Http::fake(['*' => fn () => throw new ConnectionException('down')]);
        });

        it('lets it through', function () {
            expect($this->checks->refusal('sam@unknown.test'))->toBeNull();
        });
    });

    describe('when the budget is used up with a stale clean result', function () {
        beforeEach(function () {
            Http::fake();
            UserCheckFixtures::row('example.test', daysAgo: 90);
            $this->checks = new DomainChecks('test-key', 'https://api.usercheck.test', 0, 0);
        });

        it('lets it through', function () {
            expect($this->checks->refusal('sam@example.test'))->toBeNull();
        });
    });

    describe('without a key', function () {
        beforeEach(function () {
            Http::fake();
            UserCheckFixtures::row('throwaway.test', disposable: true);
        });

        it('lets it through', function () {
            expect((new DomainChecks('', 'https://api.usercheck.test', 1000, 300))->refusal('sam@throwaway.test'))->toBeNull();
        });
    });

    describe('with blocking switched off', function () {
        beforeEach(function () {
            Http::fake();
            UserCheckFixtures::row('throwaway.test', disposable: true);
        });

        it('lets it through', function () {
            expect((new DomainChecks('test-key', 'https://api.usercheck.test', 1000, 300, false))->refusal('sam@throwaway.test'))->toBeNull();
        });
    });

    describe('with something that is not an email address', function () {
        it('lets it through', function () {
            Http::fake();
            expect($this->checks->refusal('not an address'))->toBeNull();
        });
    });
});

describe('DomainChecks::refuse()', function () {
    beforeEach(function () {
        UserCheckFixtures::feature();
        DomainChecks::useInstead($this->checks);
    });

    afterEach(fn () => DomainChecks::useInstead(null));

    describe('with a disposable domain', function () {
        it('gives the message', function () {
            Http::fake(['*' => Http::response(UserCheckFixtures::reply(disposable: true))]);
            expect(DomainChecks::refuse('sam@throwaway.test'))->toBe(DomainChecks::DISPOSABLE_MESSAGE);
        });
    });

    describe('with the feature off', function () {
        it('lets a disposable domain through', function () {
            UserCheckFixtures::feature(false);
            Http::fake(['*' => Http::response(UserCheckFixtures::reply(disposable: true))]);
            expect(DomainChecks::refuse('sam@throwaway.test'))->toBeNull();
        });
    });

    describe('when the check throws', function () {
        it('lets it through', function () {
            DomainChecks::useInstead(new class('k', 'https://api.usercheck.test', 1, 0) extends DomainChecks {

                public function refusal(string $email): ?string {
                    throw new RuntimeException('database gone');
                }

            });
            expect(DomainChecks::refuse('sam@throwaway.test'))->toBeNull();
        });
    });
});

describe('UpdateAccountRequest::domainAllowed()', function () {
    beforeEach(function () {
        UserCheckFixtures::feature();
        DomainChecks::useInstead($this->checks);
        $this->user = new UserModel(['email' => 'sam.current@example.test']);
        $this->request = new UpdateAccountRequest();
        $this->request->setUserResolver(fn () => $this->user);
        $this->failures = [];
        $this->fail = function (string $message): void {
            $this->failures[] = $message;
        };
    });

    afterEach(fn () => DomainChecks::useInstead(null));

    describe('with a new disposable address', function () {
        it('fails with the message', function () {
            Http::fake(['*' => Http::response(UserCheckFixtures::reply(disposable: true))]);
            $this->request->domainAllowed('email', 'sam@throwaway.test', $this->fail);
            expect($this->failures)->toBe([DomainChecks::DISPOSABLE_MESSAGE]);
        });
    });

    describe('with the current address on a disposable domain', function () {
        it('does not fail or ask', function () {
            Http::fake(['*' => Http::response(UserCheckFixtures::reply(disposable: true))]);
            $this->user->email = 'sam@throwaway.test';
            $this->request->domainAllowed('email', 'SAM@throwaway.test', $this->fail);
            expect($this->failures)->toBe([]);
        });
    });

    describe('with a clean new address', function () {
        it('does not fail', function () {
            Http::fake(['*' => Http::response(UserCheckFixtures::reply())]);
            $this->request->domainAllowed('email', 'sam@clean.test', $this->fail);
            expect($this->failures)->toBe([]);
        });
    });
});
