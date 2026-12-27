<?php

/**
 * @file
 * PostalSigningKeys: fetching the keys Postal publishes, and caching them, with the settings in config/services.php.
 * Fakes Postal's key set address.
 */

require_once __DIR__ . '/../../bootstrap.php';
require_once __DIR__ . '/../Support/PostalFixtures.php';

use OpenAustralia\TWFY\PostalSigningKeys;

uses(TransactionalTestCase::class);

beforeEach(function () {
    PostalFixtures::reset();
    $this->keys = twfy_laravel()->make(PostalSigningKeys::class);
    $this->jwk = PostalFixtures::key()['jwk'];
});

afterEach(fn () => PostalFixtures::restore());

describe('PostalSigningKeys::pems()', function () {
    describe('with a published RSA signing key', function () {
        beforeEach(function () {
            PostalFixtures::publish([$this->jwk]);
            $this->pems = $this->keys->pems();
        });

        it('gives one key', function () {
            expect($this->pems)->toHaveCount(1);
        });

        it('gives a key that verifies signatures', function () {
            $signature = base64_decode(PostalFixtures::sign('hello'));

            expect(openssl_verify('hello', $signature, $this->pems[0], OPENSSL_ALGO_SHA256))->toBe(1);
        });
    });

    describe('with a key without "use"', function () {
        it('takes it', function () {
            PostalFixtures::publish([array_diff_key($this->jwk, ['use' => true])]);

            expect($this->keys->pems())->toHaveCount(1);
        });
    });

    describe('with a key it cannot use', function () {
        it('gives no keys', function (array $key) {
            PostalFixtures::publish([$key + $this->jwk]);

            expect($this->keys->pems())->toBeNull();
        })->with([
            'for encryption' => [['use' => 'enc']],
            'not RSA' => [['kty' => 'oct']],
            'a modulus that is a number' => [['n' => 12345]],
            'no modulus' => [['n' => '']],
        ]);
    });

    describe('with keys it can and cannot use', function () {
        it('gives only the ones it can', function () {
            PostalFixtures::publish([['use' => 'enc'] + $this->jwk, 'not a key', $this->jwk]);

            expect($this->keys->pems())->toHaveCount(1);
        });
    });

    describe('with an answer it cannot use', function () {
        it('gives no keys', function (array|int|string $answer) {
            PostalFixtures::publish($answer);

            expect($this->keys->pems())->toBeNull();
        })->with([
            'a server error' => [500],
            'no keys' => [[]],
            'a failed connection' => ['timeout'],
        ]);
    });

    describe('when asked again', function () {
        it('uses the cached keys', function () {
            PostalFixtures::publish([$this->jwk], [$this->jwk]);
            $this->keys->pems();
            $this->keys->pems();

            expect(PostalFixtures::fetches())->toBe(1);
        });
    });

    describe('when the cached keys are 16 minutes old', function () {
        it('fetches them again', function () {
            PostalFixtures::publish([$this->jwk], [$this->jwk]);
            $this->keys->pems();
            PostalFixtures::wait(16 * 60);
            $this->keys->pems();

            expect(PostalFixtures::fetches())->toBe(2);
        });
    });

    describe('after a failed fetch', function () {
        beforeEach(function () {
            PostalFixtures::publish(500, [$this->jwk]);
            $this->keys->pems();
        });

        it('waits before fetching again', function () {
            $this->keys->pems();

            expect(PostalFixtures::fetches())->toBe(1);
        });

        it('fetches again after a minute', function () {
            PostalFixtures::wait(61);

            expect($this->keys->pems())->toHaveCount(1);
        });
    });

    describe('when asked to refresh', function () {
        beforeEach(function () {
            PostalFixtures::publish([$this->jwk], [$this->jwk], [$this->jwk]);
            $this->keys->pems();
        });

        it('waits a minute since the fetch', function () {
            PostalFixtures::wait(10);
            $this->keys->pems(true);

            expect(PostalFixtures::fetches())->toBe(1);
        });

        it('fetches after a minute', function () {
            PostalFixtures::wait(61);
            $this->keys->pems(true);

            expect(PostalFixtures::fetches())->toBe(2);
        });

        it('fetches once a minute at most', function () {
            PostalFixtures::wait(61);
            $this->keys->pems(true);
            $this->keys->pems(true);

            expect(PostalFixtures::fetches())->toBe(2);
        });
    });

    describe('when a refresh fails', function () {
        beforeEach(function () {
            PostalFixtures::publish([$this->jwk], 500);
            $this->keys->pems();
            PostalFixtures::wait(120);
        });

        it('gives the cached keys', function () {
            expect($this->keys->pems(true))->toHaveCount(1);
        });

        it('keeps them cached', function () {
            $this->keys->pems(true);

            expect($this->keys->pems())->toHaveCount(1);
        });
    });
});
