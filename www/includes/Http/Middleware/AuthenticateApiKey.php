<?php

namespace OpenAustralia\TWFY\Http\Middleware;

use Illuminate\Http\Request;
use OpenAustralia\TWFY\Http\LegacyApi;
use OpenAustralia\TWFY\Models\ApiKey;
use Symfony\Component\HttpFoundation\Response;

/**
 * Lets an API call through only with a key that works, sent as Authorization: Bearer or the key parameter.
 *
 * JSONP callers can't send headers, so the parameter stays.
 */
class AuthenticateApiKey {

    /**
     * Passes the request on with its key as the apiKey attribute, or answers with the API's error.
     *
     * @param \Illuminate\Http\Request $request
     *   The request.
     * @param \Closure(\Illuminate\Http\Request): \Symfony\Component\HttpFoundation\Response $next
     *   The rest of the request.
     */
    public function handle(Request $request, \Closure $next): Response {
        $fromHeader = $request->bearerToken();
        $fromParameter = trim((string) $request->input('key')) ?: null;
        if ($fromHeader !== null && $fromParameter !== null && !hash_equals($fromHeader, $fromParameter)) {
            return LegacyApi::error('The Authorization header and the key parameter give different API keys.', 400);
        }

        $key = $fromHeader ?? $fromParameter;
        if ($key === null) {
            return LegacyApi::error('No API key provided. Please see http://www.openaustralia.org/api/key for more information.', 401);
        }
        $apiKey = ApiKey::active()->where('api_key', $key)->first();
        if ($apiKey === null) {
            return LegacyApi::error('Invalid API key.', 401);
        }

        $request->attributes->set('apiKey', $apiKey);
        return $next($request);
    }

}
