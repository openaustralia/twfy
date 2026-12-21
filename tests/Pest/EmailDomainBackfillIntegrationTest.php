<?php

/**
 * @file
 * Checking the domains of addresses we already hold, with the UserCheck API faked. Uses fictional people and domains.
 */

require_once __DIR__ . '/../bootstrap.php';
require_once __DIR__ . '/Support/AlertFixtures.php';
require_once __DIR__ . '/Support/UserCheckFixtures.php';

use Illuminate\Support\Facades\Cache;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use OpenAustralia\TWFY\EmailDomains\Backfill;
use OpenAustralia\TWFY\Models\EmailDomainCheck;
use OpenAustralia\TWFY\Models\User as UserModel;

uses(TransactionalTestCase::class);

afterEach(fn () => UserCheckFixtures::restore());

/**
 * A user with a fictional address.
 */
function backfill_user(string $email): UserModel {
    return UserModel::create(['firstname' => 'Bea', 'lastname' => 'Backfillspec', 'email' => $email, 'password' => 'stored-hash']);
}

beforeEach(function () {
    UserCheckFixtures::reset();
    $this->checks = UserCheckFixtures::checks();
    $this->pauses = [];
    $this->pause = function (int $seconds): void {
        $this->pauses[] = $seconds;
        Cache::forget('usercheck:throttle');
    };
});

describe('Backfill::unchecked()', function () {
    it('lists each domain of a user or an alert once, in lower case', function () {
        backfill_user('one@Alpha.test');
        backfill_user('two@alpha.test');
        AlertFixtures::alert('three@beta.test', 'speaker:1');
        expect((new Backfill())->unchecked())->toEqualCanonicalizing(['alpha.test', 'beta.test']);
    });

    it('leaves out a domain that has a result, however old', function () {
        backfill_user('one@alpha.test');
        UserCheckFixtures::row('alpha.test', daysAgo: 90);
        expect((new Backfill())->unchecked())->toBe([]);
    });

    it('keeps a domain whose attempts all failed', function () {
        backfill_user('one@alpha.test');
        UserCheckFixtures::row('alpha.test', 'failed');
        expect((new Backfill())->unchecked())->toBe(['alpha.test']);
    });

    it('leaves out an address with no usable domain', function () {
        backfill_user('not-an-address');
        expect((new Backfill())->unchecked())->toBe([]);
    });
});

describe('Backfill::run()', function () {
    beforeEach(function () {
        backfill_user('one@alpha.test');
        backfill_user('two@beta.test');
        backfill_user('three@gamma.test');
    });

    describe('as a dry run', function () {
        beforeEach(function () {
            Http::fake();
            $this->summary = (new Backfill())->run($this->checks, dryRun: true, pause: $this->pause);
        });

        it('sends nothing', function () {
            Http::assertNothingSent();
        });

        it('records nothing', function () {
            expect(EmailDomainCheck::count())->toBe(0);
        });

        it('counts the unchecked domains', function () {
            expect($this->summary['unchecked'])->toBe(3);
        });

        it('says how many it would check', function () {
            expect($this->summary['planned'])->toBe(3);
        });
    });

    describe('with a limit', function () {
        it('checks no more than the limit', function () {
            Http::fake(['*' => Http::response(UserCheckFixtures::reply())]);
            (new Backfill())->run($this->checks, limit: 2, pause: $this->pause);
            Http::assertSentCount(2);
        });
    });

    describe('for real', function () {
        beforeEach(function () {
            Http::fake(['*' => Http::response(UserCheckFixtures::reply(disposable: true))]);
            $this->summary = (new Backfill())->run($this->checks, pause: $this->pause);
        });

        it('checks every unchecked domain', function () {
            expect($this->summary['checked'])->toBe(3);
        });

        it('records a result for each', function () {
            expect(EmailDomainCheck::checked()->count())->toBe(3);
        });

        it('sends only domains', function () {
            Http::assertSent(fn (Request $request) => str_starts_with($request->url(), 'https://api.usercheck.test/domain/') && !str_contains($request->url(), '@'));
        });

        it('leaves nothing unchecked', function () {
            expect((new Backfill())->unchecked())->toBe([]);
        });
    });

    describe('when UserCheck fails', function () {
        it('counts the failures', function () {
            Http::fake(['*' => Http::response('', 503)]);
            $summary = (new Backfill())->run($this->checks, pause: $this->pause);
            expect($summary['failed'])->toBe(3);
        });
    });

    describe('when only the live reserve is left', function () {
        beforeEach(function () {
            Http::fake(['*' => Http::response(UserCheckFixtures::reply())]);
            foreach (range(1, 700) as $n) {
                UserCheckFixtures::row("used$n.test", 'failed');
            }
            $this->summary = (new Backfill())->run($this->checks, pause: $this->pause);
        });

        it('sends nothing', function () {
            Http::assertNothingSent();
        });

        it('plans nothing', function () {
            expect($this->summary['planned'])->toBe(0);
        });
    });

    describe('without a key', function () {
        it('sends nothing, even when it is not a dry run', function () {
            Http::fake();
            (new Backfill())->run(UserCheckFixtures::checks(''), pause: $this->pause);
            Http::assertNothingSent();
        });
    });
});
