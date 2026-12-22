<?php

/**
 * @file
 * Postal's delivery webhooks at /postal/event, through Laravel's routes. PostalWebhookIntegrationTest covers what the
 * handler does with an event; these check the route hands it the request. Uses a handler with no signing keys, and
 * the default one only for an unsigned request, which it refuses before fetching any.
 */

require_once __DIR__ . '/../../bootstrap.php';
require_once __DIR__ . '/../Support/MemberPageStubs.php';

use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use OpenAustralia\TWFY\PostalWebhook;
use Symfony\Component\HttpFoundation\Response;

uses(TransactionalTestCase::class);

/**
 * The answer to a request to /postal/event.
 */
function postal_event(string $method, array $headers = []): Response {
    return twfy_laravel()->make(Kernel::class)->handle(Request::create('/postal/event', $method, [], [], [], $headers, '{"event":"MessageSent"}'));
}

beforeEach(function () {
    MemberPageStubs::bind();
    twfy_laravel()->instance(PostalWebhook::class, new PostalWebhook(fn (bool $refresh): ?array => null));
});

afterEach(function () {
    twfy_laravel()->forgetInstance(PostalWebhook::class);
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

describe('POST /postal/event with the default handler', function () {
    it('refuses an unsigned request', function () {
        twfy_laravel()->forgetInstance(PostalWebhook::class);

        expect(postal_event('POST')->getStatusCode())->toBe(403);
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
