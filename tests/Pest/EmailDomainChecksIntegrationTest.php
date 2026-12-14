<?php

/**
 * @file
 * Asking UserCheck about the domain of an email address, with the API faked. Uses fictional domains.
 */

require_once __DIR__ . '/../bootstrap.php';

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use OpenAustralia\TWFY\EmailDomains\DomainChecks;
use OpenAustralia\TWFY\Models\EmailDomainCheck;

uses(TransactionalTestCase::class);

/**
 * A domain check made some days ago, for the budget and memory specs.
 */
function domain_check_row(string $domain, string $outcome = 'checked', int $daysAgo = 1, bool $disposable = false): EmailDomainCheck {
    $verdict = $outcome === 'checked'
      ? ['disposable' => $disposable, 'relay_domain' => false, 'mx' => true, 'spam' => false, 'blocklisted' => false]
      : [];
    return EmailDomainCheck::create([
        'domain' => $domain,
        'outcome' => $outcome,
        'checked_at' => DB::raw("NOW() - INTERVAL $daysAgo DAY"),
    ] + $verdict);
}

/**
 * What UserCheck says about a domain.
 *
 * @return array<string, mixed>
 */
function usercheck_reply(bool $disposable = false, bool $relay = false, bool $mx = true, bool $spam = false): array {
    return [
        'status' => 200,
        'domain' => 'example.test',
        'mx' => $mx,
        'disposable' => $disposable,
        'public_domain' => false,
        'relay_domain' => $relay,
        'spam' => $spam,
        'blocklisted' => false,
    ];
}

beforeEach(function () {
    twfy_laravel();
    Cache::forget('usercheck:throttle');
    // Stubs from an earlier spec would otherwise stay registered, and the first one registered wins.
    Http::swap(new HttpFactory());
    Http::preventStrayRequests();
    $this->checks = new DomainChecks('test-key', 'https://api.usercheck.test', 1000, 300);
});

describe('DomainChecks::domainOf()', function () {
    it('takes the text after the last @, in lower case', function (string $email, ?string $domain) {
        expect(DomainChecks::domainOf($email))->toBe($domain);
    })->with([
        'plain address' => ['Alice@Example.ORG', 'example.org'],
        'more than one @' => ['a@b@example.org', 'example.org'],
        'surrounding spaces' => ['  alice@example.org ', 'example.org'],
        'no @' => ['alice.example.org', null],
        'nothing after the @' => ['alice@', null],
        'a space in the domain' => ['alice@exa mple.org', null],
        'no dot in the domain' => ['alice@localhost', null],
        'a path in the domain' => ['alice@example.org/x', null],
    ]);
});

describe('DomainChecks::enabled()', function () {
    it('is on with a key', function () {
        expect($this->checks->enabled())->toBeTrue();
    });

    it('is off without a key', function () {
        expect((new DomainChecks('', 'https://api.usercheck.test', 1000, 300))->enabled())->toBeFalse();
    });
});

describe('DomainChecks::check()', function () {
    describe('with a disposable domain', function () {
        beforeEach(function () {
            Http::fake(['*' => Http::response(usercheck_reply(disposable: true))]);
            $this->result = $this->checks->check('Alice@Throwaway.test');
        });

        it('returns a checked result', function () {
            expect($this->result->outcome)->toBe('checked');
        });

        it('says the domain is disposable', function () {
            expect($this->result->disposable)->toBeTrue();
        });

        it('stores the domain in lower case', function () {
            expect(EmailDomainCheck::first()->domain)->toBe('throwaway.test');
        });

        it('sends only the domain', function () {
            Http::assertSent(fn (Request $request) => $request->url() === 'https://api.usercheck.test/domain/throwaway.test');
        });

        it('sends the key as a bearer token', function () {
            Http::assertSent(fn (Request $request) => $request->header('Authorization') === ['Bearer test-key']);
        });
    });

    describe('with a relay domain that has no mailbox', function () {
        beforeEach(function () {
            Http::fake(['*' => Http::response(usercheck_reply(relay: true, mx: false, spam: true))]);
            $this->result = $this->checks->check('alice@forwarder.test');
        });

        it('keeps the relay flag', function () {
            expect($this->result->relay_domain)->toBeTrue();
        });

        it('keeps the no mailbox flag', function () {
            expect($this->result->mx)->toBeFalse();
        });

        it('keeps the spam flag', function () {
            expect($this->result->spam)->toBeTrue();
        });
    });

    describe('without a key', function () {
        beforeEach(function () {
            Http::fake();
            $this->result = (new DomainChecks('', 'https://api.usercheck.test', 1000, 300))->check('alice@example.test');
        });

        it('returns null', function () {
            expect($this->result)->toBeNull();
        });

        it('sends nothing', function () {
            Http::assertNothingSent();
        });

        it('records nothing', function () {
            expect(EmailDomainCheck::count())->toBe(0);
        });
    });

    describe('with something that is not an email address', function () {
        it('sends nothing', function () {
            Http::fake();
            $this->checks->check('not an email');
            Http::assertNothingSent();
        });
    });

    describe('with a result from the last 28 days', function () {
        beforeEach(function () {
            Http::fake();
            domain_check_row('recent.test', daysAgo: 27, disposable: true);
            $this->result = $this->checks->check('alice@recent.test');
        });

        it('returns the result it has', function () {
            expect($this->result->disposable)->toBeTrue();
        });

        it('sends nothing', function () {
            Http::assertNothingSent();
        });

        it('records nothing new', function () {
            expect(EmailDomainCheck::count())->toBe(1);
        });
    });

    describe('with a result older than 28 days', function () {
        beforeEach(function () {
            Http::fake(['*' => Http::response(usercheck_reply(disposable: false))]);
            domain_check_row('stale.test', daysAgo: 29, disposable: true);
            $this->result = $this->checks->check('alice@stale.test');
        });

        it('asks again', function () {
            Http::assertSentCount(1);
        });

        it('returns the new result', function () {
            expect($this->result->disposable)->toBeFalse();
        });
    });

    describe('when UserCheck is throttling us', function () {
        beforeEach(function () {
            Http::fake(['*' => Http::response(['status' => 429], 429)]);
            $this->result = $this->checks->check('alice@example.test');
        });

        it('returns null', function () {
            expect($this->result)->toBeNull();
        });

        it('records a failed attempt', function () {
            expect(EmailDomainCheck::first()->outcome)->toBe('failed');
        });
    });

    describe('when UserCheck is down', function () {
        it('records a failed attempt', function () {
            Http::fake(['*' => Http::response('', 503)]);
            $this->checks->check('alice@example.test');
            expect(EmailDomainCheck::first()->outcome)->toBe('failed');
        });
    });

    describe('when the request times out', function () {
        beforeEach(function () {
            Http::fake(fn () => throw new ConnectionException('timed out'));
            $this->result = $this->checks->check('alice@example.test');
        });

        it('returns null', function () {
            expect($this->result)->toBeNull();
        });

        it('records a failed attempt', function () {
            expect(EmailDomainCheck::first()->outcome)->toBe('failed');
        });
    });

    describe('when the reply is not what we expect', function () {
        it('records a failed attempt', function () {
            Http::fake(['*' => Http::response(['status' => 200])]);
            $this->checks->check('alice@example.test');
            expect(EmailDomainCheck::first()->outcome)->toBe('failed');
        });
    });

    describe('when UserCheck rejects the domain as invalid', function () {
        it('records a failed attempt', function () {
            Http::fake(['*' => Http::response(['status' => 400], 400)]);
            $this->checks->check('alice@example.test');
            expect(EmailDomainCheck::first()->outcome)->toBe('failed');
        });
    });

    describe('when the monthly limit is used up', function () {
        beforeEach(function () {
            Http::fake();
            foreach (range(1, 1000) as $n) {
                domain_check_row("used$n.test", 'failed');
            }
            $this->result = $this->checks->check('alice@example.test');
        });

        it('returns null', function () {
            expect($this->result)->toBeNull();
        });

        it('sends nothing', function () {
            Http::assertNothingSent();
        });

        it('records nothing', function () {
            expect(EmailDomainCheck::count())->toBe(1000);
        });
    });

    describe('when only the live reserve is left', function () {
        beforeEach(function () {
            Http::fake(['*' => Http::response(usercheck_reply())]);
            foreach (range(1, 700) as $n) {
                domain_check_row("used$n.test", 'failed');
            }
        });

        it('lets a live check through', function () {
            expect($this->checks->check('alice@example.test'))->not->toBeNull();
        });

        it('holds back a check made on demand', function () {
            expect($this->checks->check('alice@example.test', live: false))->toBeNull();
        });
    });

    describe('when a lookup was made in the last second', function () {
        beforeEach(function () {
            Http::fake();
            Cache::put('usercheck:throttle', 1, 60);
            $this->result = $this->checks->check('alice@example.test');
        });

        it('returns null', function () {
            expect($this->result)->toBeNull();
        });

        it('sends nothing', function () {
            Http::assertNothingSent();
        });

        it('records nothing', function () {
            expect(EmailDomainCheck::count())->toBe(0);
        });
    });
});

describe('DomainChecks::used()', function () {
    it('counts failed attempts as well as results', function () {
        domain_check_row('a.test');
        domain_check_row('b.test', 'failed');
        expect($this->checks->used())->toBe(2);
    });

    it('leaves out attempts older than 31 days', function () {
        domain_check_row('a.test', daysAgo: 32);
        expect($this->checks->used())->toBe(0);
    });
});

describe('DomainChecks::latest()', function () {
    it('returns the newest result, however old', function () {
        domain_check_row('old.test', daysAgo: 90, disposable: true);
        expect(DomainChecks::latest('old.test')->disposable)->toBeTrue();
    });

    it('ignores a failed attempt', function () {
        domain_check_row('old.test', daysAgo: 90, disposable: true);
        domain_check_row('old.test', 'failed', daysAgo: 1);
        expect(DomainChecks::latest('old.test')->outcome)->toBe('checked');
    });

    it('is null for a domain never checked', function () {
        expect(DomainChecks::latest('never.test'))->toBeNull();
    });
});
