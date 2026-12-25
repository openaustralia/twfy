<?php

/**
 * @file
 */

use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use OpenAustralia\TWFY\PostalSigningKeys;

/**
 * Key pairs, events and a faked key set for the Postal specs. Uses fictional addresses and never contacts Postal.
 */
final class PostalFixtures {

    const NOW = '2026-09-21 10:00:00';

    /**
     * Key pairs made so far, by name, as making one is slow.
     *
     * @var array<string, array{private: \OpenSSLAsymmetricKey, pem: string, jwk: array<string, string>}>
     */
    private static array $keys = [];

    /**
     * A fresh Http facade that refuses stray requests, an empty key cache, quiet logs, and the clock stopped at NOW.
     */
    public static function reset(): void {
        twfy_laravel();
        config(['logging.default' => 'null']);
        Http::swap(new HttpFactory());
        Http::preventStrayRequests();
        Cache::forget(PostalSigningKeys::CACHE_KEY);
        Carbon::setTestNow(self::NOW);
    }

    /**
     * Puts back the real Http factory, logging and clock, so no later spec file inherits the fakes.
     */
    public static function restore(): void {
        config(['logging.default' => 'errorlog']);
        Http::swap(new HttpFactory());
        Carbon::setTestNow();
    }

    /**
     * A key pair, the same one each time for a name: Postal's own key, or another.
     *
     * @return array{private: \OpenSSLAsymmetricKey, pem: string, jwk: array<string, string>}
     *   The private key, the public key as PEM, and the public key as Postal publishes it.
     */
    public static function key(string $name = 'postal'): array {
        if (!isset(self::$keys[$name])) {
            $private = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
            $details = openssl_pkey_get_details($private);
            $base64url = fn (string $bytes): string => rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
            self::$keys[$name] = [
                'private' => $private,
                'pem' => $details['key'],
                'jwk' => ['kty' => 'RSA', 'alg' => 'RS256', 'use' => 'sig', 'kid' => $name, 'n' => $base64url($details['rsa']['n']), 'e' => $base64url($details['rsa']['e'])],
            ];
        }
        return self::$keys[$name];
    }

    /**
     * The X-Postal-Signature-256 header for a body, signed with a named key.
     */
    public static function sign(string $body, string $key = 'postal'): string {
        openssl_sign($body, $signature, self::key($key)['private'], OPENSSL_ALGO_SHA256);
        return base64_encode($signature);
    }

    /**
     * Fakes Postal's key set address, answering each fetch in turn: a list of JWKs to publish, a status code to fail
     * with, or 'timeout' for a connection that fails.
     */
    public static function publish(array|int|string ...$answers): void {
        Http::swap(new HttpFactory());
        Http::preventStrayRequests();
        $sequence = Http::sequence();
        foreach ($answers as $answer) {
            if ($answer === 'timeout') {
                $sequence->pushFailedConnection();
            } elseif (is_int($answer)) {
                $sequence->push('', $answer);
            } else {
                $sequence->push(['keys' => $answer]);
            }
        }
        Http::fake(['*' => $sequence]);
    }

    /**
     * How many times the key set was fetched.
     */
    public static function fetches(): int {
        return count(Http::recorded());
    }

    /**
     * Moves the clock on.
     */
    public static function wait(int $seconds): void {
        Carbon::setTestNow(Carbon::now()->addSeconds($seconds));
    }

    /**
     * A MessageDeliveryFailed event for mail we sent.
     */
    public static function failed(string $to = 'alice@example.invalid', string $output = '550 5.1.1 The email account does not exist', ?string $tag = 'alert', ?int $timestamp = 1790000000): string {
        $message = ['id' => 1, 'to' => $to] + ($tag === null ? [] : ['tag' => $tag]);
        return json_encode([
            'event' => 'MessageDeliveryFailed',
            'payload' => ['message' => $message, 'status' => 'HardFail', 'details' => "Message for $to was rejected", 'output' => $output],
            'uuid' => 'example-uuid',
        ] + ($timestamp === null ? [] : ['timestamp' => $timestamp]));
    }

    /**
     * A MessageBounced event, about the original message we sent.
     */
    public static function bounced(string $to = 'alice@example.invalid'): string {
        return json_encode([
            'event' => 'MessageBounced',
            'payload' => [
                'original_message' => ['id' => 1, 'to' => $to, 'tag' => 'alert'],
                'bounce' => ['id' => 2, 'subject' => 'Undelivered Mail Returned to Sender'],
            ],
            'timestamp' => 1790000000,
            'uuid' => 'example-uuid',
        ]);
    }

}
