<?php

/**
 * @file
 * PostalWebhook: a raw body and signature in, an HTTP status and suppressions out. Signs with generated keys and
 * fakes Postal's key set address. Uses fictional addresses.
 */

require_once __DIR__ . '/../../bootstrap.php';
require_once __DIR__ . '/../Support/PostalFixtures.php';

use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Log;
use OpenAustralia\TWFY\EmailSuppressions;
use OpenAustralia\TWFY\Models\EmailSuppression;
use OpenAustralia\TWFY\PostalWebhook;

uses(TransactionalTestCase::class);

beforeEach(function () {
    PostalFixtures::reset();
    PostalFixtures::publish([PostalFixtures::key()['jwk']]);
    $this->webhook = twfy_laravel()->make(PostalWebhook::class);
    $this->post = fn (string $body, string $key = 'postal'): int => $this->webhook->handle($body, PostalFixtures::sign($body, $key));
    $this->suppressed = fn (string $email = 'alice@example.invalid'): bool => EmailSuppressions::isSuppressed($email);
    $this->rows = fn (): int => EmailSuppression::where('email', 'alice@example.invalid')->count();
});

afterEach(fn () => PostalFixtures::restore());

describe('PostalWebhook::handle()', function () {
    describe('with a signed hard fail', function () {
        beforeEach(function () {
            $this->status = ($this->post)(PostalFixtures::failed());
            $this->row = EmailSuppression::where('email', 'alice@example.invalid')->first();
        });

        it('answers 200', function () {
            expect($this->status)->toBe(200);
        });

        it('records the event', function () {
            expect($this->row->postal_event)->toBe('MessageDeliveryFailed');
        });

        it('records the reply', function () {
            expect($this->row->reply_excerpt)->toBe('550 5.1.1 The email account does not exist');
        });

        it('records when it failed', function () {
            expect((string) $this->row->suppressed_at)->toBe(date('Y-m-d H:i:s', 1790000000));
        });
    });

    describe('with a signed bounce report', function () {
        it('suppresses the original recipient', function () {
            ($this->post)(PostalFixtures::bounced());

            expect(EmailSuppression::where('email', 'alice@example.invalid')->value('postal_event'))->toBe('MessageBounced');
        });
    });

    describe('with a mixed-case recipient', function () {
        it('suppresses the address in lower case', function () {
            ($this->post)(PostalFixtures::failed('  Alice@Example.INVALID '));

            expect(($this->rows)())->toBe(1);
        });
    });

    describe('with a tag we set', function () {
        it('suppresses the recipient', function (string $tag) {
            ($this->post)(PostalFixtures::failed(tag: $tag));

            expect(($this->suppressed)())->toBeTrue();
        })->with(PostalWebhook::OUR_TAGS);
    });

    describe('with mail we did not tag', function () {
        it('suppresses nothing', function (?string $tag) {
            ($this->post)(PostalFixtures::failed(tag: $tag));

            expect(($this->suppressed)())->toBeFalse();
        })->with(['no tag' => [null], 'empty' => [''], 'another prefix' => ['alert-123'], 'not ours' => ['something-else']]);
    });

    describe('with a refusal that blames our server', function () {
        it('suppresses nothing', function (string $reply) {
            ($this->post)(PostalFixtures::failed(output: $reply));

            expect(($this->suppressed)())->toBeFalse();
        })->with(['550 5.7.1 Service unavailable, sender blocked', '550-5.7.26 This mail is unauthenticated', ' 550 5.7.1 sender blocked']);
    });

    describe('with a reply that only mentions 5.7', function () {
        it('suppresses the recipient', function () {
            ($this->post)(PostalFixtures::failed(output: '550 5.1.1 user unknown (not 5.7.1)'));

            expect(($this->suppressed)())->toBeTrue();
        });
    });

    describe('with an event it does not act on', function () {
        beforeEach(function () {
            $this->postEvent = fn (string $event): int => ($this->post)(json_encode(['event' => $event, 'payload' => ['message' => ['to' => 'alice@example.invalid', 'tag' => 'alert']]]));
        });

        it('answers 200', function (string $event) {
            expect(($this->postEvent)($event))->toBe(200);
        })->with(['MessageDelayed', 'MessageHeld', 'MessageSent', 'DomainDNSError', 'SomethingNew']);

        it('suppresses nothing', function (string $event) {
            ($this->postEvent)($event);

            expect(($this->suppressed)())->toBeFalse();
        })->with(['MessageDelayed', 'MessageHeld', 'MessageSent', 'DomainDNSError', 'SomethingNew']);
    });

    describe('with a body that is not an event', function () {
        it('answers 200', function (string $body) {
            expect(($this->post)($body))->toBe(200);
        })->with([
            'not JSON' => ['not json at all'],
            'a message that is not an object' => [json_encode(['event' => 'MessageDeliveryFailed', 'payload' => ['message' => 'not an object']])],
        ]);
    });

    describe('without a signature', function () {
        it('answers 403', function (?string $signature) {
            expect($this->webhook->handle(PostalFixtures::failed(), $signature))->toBe(403);
        })->with(['none' => [null], 'empty' => ['']]);

        it('fetches no keys', function () {
            $this->webhook->handle(PostalFixtures::failed(), null);

            expect(PostalFixtures::fetches())->toBe(0);
        });
    });

    describe('with a signature that is not Postal\'s', function () {
        it('answers 403', function (Closure $signature) {
            expect($this->webhook->handle(PostalFixtures::failed(), $signature()))->toBe(403);
        })->with([
            'another key' => [fn () => PostalFixtures::sign(PostalFixtures::failed(), 'other')],
            'another body' => [fn () => PostalFixtures::sign(PostalFixtures::failed('bob@example.invalid'))],
            'not base64' => [fn () => '!!! not base64 !!!'],
        ]);

        it('suppresses nothing', function () {
            ($this->post)(PostalFixtures::failed(), 'other');

            expect(($this->suppressed)())->toBeFalse();
        });
    });

    describe('when Postal publishes two keys', function () {
        it('accepts either', function () {
            PostalFixtures::publish([PostalFixtures::key('other')['jwk'], PostalFixtures::key()['jwk']]);

            expect(($this->post)(PostalFixtures::failed()))->toBe(200);
        });
    });

    describe('when the keys are unavailable', function () {
        beforeEach(function () {
            PostalFixtures::publish(500);
            $this->status = ($this->post)(PostalFixtures::failed());
        });

        it('answers 503, so Postal retries', function () {
            expect($this->status)->toBe(503);
        });

        it('suppresses nothing', function () {
            expect(($this->suppressed)())->toBeFalse();
        });
    });

    describe('when Postal has rotated its key', function () {
        beforeEach(function () {
            PostalFixtures::publish([PostalFixtures::key('old')['jwk']], [PostalFixtures::key()['jwk']]);
            twfy_laravel()->make(PostalWebhook::class)->handle('{}', PostalFixtures::sign('{}', 'old'));
            PostalFixtures::wait(61);
            $this->status = ($this->post)(PostalFixtures::failed());
        });

        it('fetches the new key', function () {
            expect(PostalFixtures::fetches())->toBe(2);
        });

        it('answers 200', function () {
            expect($this->status)->toBe(200);
        });
    });

    describe('when a fresh copy of the keys fails', function () {
        it('answers 403', function () {
            PostalFixtures::publish([PostalFixtures::key('old')['jwk']], 500);
            PostalFixtures::wait(61);

            expect(($this->post)(PostalFixtures::failed()))->toBe(403);
        });
    });

    describe('with a repeated failure', function () {
        it('keeps one suppression', function () {
            ($this->post)(PostalFixtures::failed());
            ($this->post)(PostalFixtures::failed());
            ($this->post)(PostalFixtures::bounced());

            expect(($this->rows)())->toBe(1);
        });
    });

    describe('after the suppression is lifted', function () {
        beforeEach(function () {
            ($this->post)(PostalFixtures::failed());
            EmailSuppressions::lift('alice@example.invalid');
        });

        describe('with a new failure', function () {
            beforeEach(fn () => ($this->post)(PostalFixtures::failed(timestamp: time() + 3600)));

            it('suppresses the recipient again', function () {
                expect(($this->suppressed)())->toBeTrue();
            });

            it('keeps the lifted suppression', function () {
                expect(($this->rows)())->toBe(2);
            });
        });

        describe('with the same failure, retried', function () {
            beforeEach(fn () => ($this->post)(PostalFixtures::failed()));

            it('leaves the recipient alone', function () {
                expect(($this->suppressed)())->toBeFalse();
            });

            it('adds no suppression', function () {
                expect(($this->rows)())->toBe(1);
            });
        });

        describe('with a failure with no time', function () {
            it('leaves the recipient alone', function () {
                ($this->post)(PostalFixtures::failed(timestamp: null));

                expect(($this->suppressed)())->toBeFalse();
            });
        });
    });

    describe('with a failure with no time', function () {
        it('suppresses an address never lifted', function () {
            ($this->post)(PostalFixtures::failed(timestamp: null));

            expect(($this->suppressed)())->toBeTrue();
        });
    });

    describe('when it logs', function () {
        beforeEach(function () {
            $this->logged = [];
            Log::listen(function (MessageLogged $event): void {
                $this->logged[] = $event->message;
            });
            ($this->post)(PostalFixtures::failed());
        });

        it('names the event', function () {
            expect(implode(' ', $this->logged))->toContain('MessageDeliveryFailed');
        });

        it('leaves out the address', function () {
            expect(implode(' ', $this->logged))->not->toContain('example.invalid');
        });
    });
});

describe('PostalWebhook::blamesOurServer()', function () {
    it('says whether the reply blames us', function (?string $reply, bool $expected) {
        expect(PostalWebhook::blamesOurServer($reply))->toBe($expected);
    })->with([
        'a 5.7.1 refusal' => ['550 5.7.1 blocked', true],
        'a 5.7.26 refusal' => ['550-5.7.26 unauthenticated', true],
        'leading whitespace' => ["  550 5.7.1 blocked\n", true],
        'a missing address' => ['550 5.1.1 no such user', false],
        '5.7 only mentioned' => ['550 5.1.1 user unknown (not 5.7.1)', false],
        'no reply' => [null, false],
    ]);
});
