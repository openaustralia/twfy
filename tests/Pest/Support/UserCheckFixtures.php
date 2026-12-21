<?php

/**
 * @file
 */

use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use OpenAustralia\TWFY\EmailDomains\DomainChecks;
use OpenAustralia\TWFY\Features\UserFeatures;
use OpenAustralia\TWFY\Models\EmailDomainCheck;

/**
 * Rows and replies the domain check specs need, using fictional domains and a faked UserCheck API.
 */
final class UserCheckFixtures {

    /**
     * A domain check made some days ago.
     *
     * @param array<string, bool> $flags
     *   Verdict columns to change from a clean result: relay_domain, mx, spam, blocklisted.
     */
    public static function row(string $domain, string $outcome = 'checked', int $daysAgo = 1, bool $disposable = false, array $flags = []): EmailDomainCheck {
        $verdict = $outcome === 'checked'
          ? $flags + ['disposable' => $disposable, 'relay_domain' => false, 'mx' => true, 'spam' => false, 'blocklisted' => false]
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
     *   The JSON body of a successful reply.
     */
    public static function reply(bool $disposable = false, bool $relay = false, bool $mx = true, bool $spam = false): array {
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

    /**
     * A checker aimed at the fake API, with the usual limits.
     */
    public static function checks(string $key = 'test-key'): DomainChecks {
        return new DomainChecks($key, 'https://api.usercheck.test', 1000, 300);
    }

    /**
     * Switches the email domain checks feature on or off for the whole site.
     */
    public static function feature(bool $on = true): void {
        UserFeatures::setSite(UserFeatures::EMAIL_DOMAIN_CHECKS, $on);
    }

    /**
     * Takes the faked Http factory off the facade, so no later spec file inherits it.
     */
    public static function restore(): void {
        Http::swap(new HttpFactory());
    }

    /**
     * A fresh Http facade and an unthrottled cache, so stubs from an earlier spec can't answer this one. The first
     * stub registered wins, and the facade keeps them between specs.
     */
    public static function reset(): void {
        twfy_laravel();
        Cache::forget('usercheck:throttle');
        Http::swap(new HttpFactory());
        Http::preventStrayRequests();
    }

}
