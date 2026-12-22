<?php

namespace OpenAustralia\TWFY;

use Illuminate\Container\Attributes\Config;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * The public keys Postal publishes for the key it signs webhooks with.
 *
 * Postal signs with one installation-wide key and publishes the matching
 * public key as a JWK Set at a well-known address, so we check signatures
 * against whatever it publishes now rather than holding our own copy. A key
 * rotation on the Postal server then needs no change here.
 * See https://docs.postalserver.io/developer/webhooks
 */
final class PostalSigningKeys {

    const CACHE_KEY = 'postal:signing-keys';

    /**
     * Takes its settings from config/services.php, which explains each.
     */
    public function __construct(
      #[Config('services.postal.jwks_url')] private string $url,
      #[Config('services.postal.timeout')] private int $timeout,
      #[Config('services.postal.cache_ttl')] private int $cacheTtl,
      #[Config('services.postal.failure_ttl')] private int $failureTtl,
      #[Config('services.postal.refresh_interval')] private int $refreshInterval,
    ) {
    }

    /**
     * PEM public keys Postal currently publishes for signatures.
     *
     * @param bool $refresh
     *   True when a signature failed against the cached keys, which may mean
     *   Postal has rotated its key since. It refetches, but not more than once
     *   a minute.
     *
     * @return string[]|null
     *   The keys, or null if they can't be determined.
     */
    public function pems(bool $refresh = false): ?array {
        $answer = $this->cachedAnswer($refresh);
        if ($answer !== null) {
            return $answer['pems'];
        }

        // Concurrent webhooks that all find the cache stale queue here, and
        // each looks again once it has the lock, so only the first fetches.
        // One that waits too long fetches without it.
        try {
            return Cache::lock(self::CACHE_KEY . ':lock', $this->timeout * 2)
              ->block($this->timeout * 2, fn (): ?array => $this->cachedOrFetched($refresh));
        } catch (LockTimeoutException) {
            return $this->cachedOrFetched($refresh);
        }
    }

    /**
     * The cache's answer if it has one now, or freshly fetched keys, cached.
     *
     * @return string[]|null
     *   The keys, or null if they can't be determined.
     */
    private function cachedOrFetched(bool $refresh): ?array {
        $answer = $this->cachedAnswer($refresh);
        if ($answer !== null) {
            return $answer['pems'];
        }

        $now = Carbon::now()->getTimestamp();
        $cached = Cache::get(self::CACHE_KEY);
        $pems = $this->fetch();
        if ($pems === null && $refresh && !empty($cached['pems'])) {
            // Keep the keys we have. The failure only has to hold off the
            // next refresh.
            $this->remember($cached['pems'], $cached['expires'], $now);
            return $cached['pems'];
        }

        $this->remember($pems, $now + ($pems === null ? $this->failureTtl : $this->cacheTtl), $now);
        return $pems;
    }

    /**
     * What the cache says to return without fetching, wrapped in an array
     * because a cached failure legitimately returns null keys. Null means the
     * cache has no answer and the keys have to be fetched.
     *
     * @return array{pems: string[]|null}|null
     *   The keys to return, or null.
     */
    private function cachedAnswer(bool $refresh): ?array {
        $cached = Cache::get(self::CACHE_KEY);
        if (!is_array($cached)) {
            return null;
        }
        $now = Carbon::now()->getTimestamp();
        $fresh = $refresh ? $now - $cached['fetched'] < $this->refreshInterval : $cached['expires'] > $now;
        return $fresh ? ['pems' => $cached['pems']] : null;
    }

    /**
     * Caches the keys, or a failure, until they expire.
     */
    private function remember(?array $pems, int $expires, int $fetched): void {
        Cache::put(self::CACHE_KEY, ['expires' => $expires, 'fetched' => $fetched, 'pems' => $pems], max(1, $expires - $fetched));
    }

    /**
     * Fetches the key set and converts the signing keys to PEM.
     *
     * @return string[]|null
     *   The keys, or null if the fetch or the response was unusable.
     */
    private function fetch(): ?array {
        try {
            $response = Http::connectTimeout($this->timeout)->timeout($this->timeout)->get($this->url);
        } catch (\Throwable) {
            return null;
        }
        $keys = $response->ok() ? $response->json('keys') : null;
        if (!is_array($keys)) {
            return null;
        }

        $pems = array_values(array_filter(array_map(self::signingKeyPem(...), $keys)));
        return $pems === [] ? null : $pems;
    }

    /**
     * Only RSA keys marked for signature use are taken. "use" is optional in
     * RFC 7517, so a key without one is accepted, while an encryption key
     * never is.
     */
    private static function signingKeyPem(mixed $jwk): ?string {
        if (!is_array($jwk) || ($jwk['kty'] ?? null) !== 'RSA') {
            return null;
        }
        if (isset($jwk['use']) && $jwk['use'] !== 'sig') {
            return null;
        }
        if (!is_string($jwk['n'] ?? null) || !is_string($jwk['e'] ?? null)) {
            return null;
        }

        $n = self::base64UrlDecode($jwk['n']);
        $e = self::base64UrlDecode($jwk['e']);
        if ($n === '' || $e === '') {
            return null;
        }

        $rsaPublicKey = self::derSequence(self::derInteger($n) . self::derInteger($e));
        // rsaEncryption, with NULL parameters.
        $algorithm = self::derSequence("\x06\x09\x2A\x86\x48\x86\xF7\x0D\x01\x01\x01\x05\x00");
        $spki = self::derSequence($algorithm . self::derTlv("\x03", "\x00" . $rsaPublicKey));

        return "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode($spki), 64, "\n") . "-----END PUBLIC KEY-----\n";
    }

    /**
     * Decodes base64url, or gives '' for anything that isn't.
     */
    private static function base64UrlDecode(string $value): string {
        return base64_decode(strtr($value, '-_', '+/'), true) ?: '';
    }

    /**
     * An unsigned big-endian integer, with a leading zero byte if the top bit
     * is set so it isn't read as negative.
     */
    private static function derInteger(string $bytes): string {
        $bytes = ltrim($bytes, "\x00");
        if ($bytes === '' || (ord($bytes[0]) & 0x80)) {
            $bytes = "\x00" . $bytes;
        }
        return self::derTlv("\x02", $bytes);
    }

    /**
     * A DER SEQUENCE of the given contents.
     */
    private static function derSequence(string $contents): string {
        return self::derTlv("\x30", $contents);
    }

    /**
     * A DER tag, length and value.
     */
    private static function derTlv(string $tag, string $contents): string {
        $length = strlen($contents);
        if ($length < 0x80) {
            $encoded = chr($length);
        } else {
            $bytes = ltrim(pack('N', $length), "\x00");
            $encoded = chr(0x80 | strlen($bytes)) . $bytes;
        }
        return $tag . $encoded . $contents;
    }

}
