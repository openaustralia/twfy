<?php

/**
 * @file
 * Postal's delivery webhooks at /postal/event, through Laravel's routes. Postal/WebhookIntegrationTest covers what the
 * handler does with an event; these check the route hands it the request. Fakes Postal's key set address, as down unless a spec publishes a key.
 */

require_once __DIR__ . '/../../bootstrap.php';
require_once __DIR__ . '/../Support/MemberPageStubs.php';
require_once __DIR__ . '/../Support/PostalFixtures.php';

use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use OpenAustralia\TWFY\EmailSuppressions;
use Symfony\Component\HttpFoundation\Response;

uses(TransactionalTestCase::class);

/**
 * The answer to a request to /postal/event.
 */
function postal_event(string $method, array $headers = [], string $body = '{"event":"MessageSent"}'): Response {
    return twfy_laravel()->make(Kernel::class)->handle(Request::create('/postal/event', $method, [], [], [], $headers, $body));
}

beforeEach(function () {
    MemberPageStubs::bind();
    PostalFixtures::reset();
    PostalFixtures::publish(500);
});

afterEach(function () {
    PostalFixtures::restore();
    MemberPageStubs::restoreVisitor();
    laravel_spec_new_request();
});

describe('POST /postal/event', function () {
    it('refuses an unsigned request', function () {
        expect(postal_event('POST')->getStatusCode())->toBe(403);
    });

    it('checks a signed one against the keys', function () {
        expect(postal_event('POST', ['HTTP_X_POSTAL_SIGNATURE_256' => 'c2lnbmF0dXJl'])->getStatusCode())->toBe(503);
    });

    it('answers with no body', function () {
        expect(postal_event('POST')->getContent())->toBe('');
    });

    it('sets no cookie', function () {
        expect(postal_event('POST')->headers->getCookies())->toBe([]);
    });
});

describe('POST /postal/event with Postal\'s signature', function () {
    beforeEach(function () {
        PostalFixtures::publish([PostalFixtures::key()['jwk']]);
        $body = PostalFixtures::failed();
        $this->response = postal_event('POST', ['HTTP_X_POSTAL_SIGNATURE_256' => PostalFixtures::sign($body)], $body);
    });

    it('answers 200', function () {
        expect($this->response->getStatusCode())->toBe(200);
    });

    it('suppresses the recipient', function () {
        expect(EmailSuppressions::isSuppressed('alice@example.invalid'))->toBeTrue();
    });
});

describe('GET /postal/event', function () {
    it('answers 405', function () {
        expect(postal_event('GET')->getStatusCode())->toBe(405);
    });

    it('says to POST', function () {
        expect(postal_event('GET')->headers->get('Allow'))->toBe('POST');
    });
});
