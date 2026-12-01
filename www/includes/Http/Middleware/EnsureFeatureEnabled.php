<?php

namespace OpenAustralia\TWFY\Http\Middleware;

use Illuminate\Http\Request;
use OpenAustralia\TWFY\Features\UserFeatures;
use Symfony\Component\HttpFoundation\Response;

/**
 * Answers 404 unless the person using the site can see a feature, so a page not ready for everyone looks like it is
 * not there.
 */
class EnsureFeatureEnabled {

    /**
     * Passes the request on when the feature is on for the person, and answers 404 when it is not.
     *
     * @param \Illuminate\Http\Request $request
     *   The request.
     * @param \Closure(\Illuminate\Http\Request): \Symfony\Component\HttpFoundation\Response $next
     *   The rest of the request.
     * @param string $feature
     *   The feature's name.
     */
    public function handle(Request $request, \Closure $next, string $feature): Response {
        if (!UserFeatures::enabledForCurrentUser($feature)) {
            abort(404);
        }
        return $next($request);
    }

}
