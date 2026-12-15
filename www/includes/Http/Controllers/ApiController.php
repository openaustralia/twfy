<?php

namespace OpenAustralia\TWFY\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use OpenAustralia\TWFY\Http\LegacyApi;

/**
 * The API, its front page and its documentation, answered by the legacy API code in www/docs/api.
 */
class ApiController {

    /**
     * The API's front page.
     */
    public function index(): Response {
        return LegacyApi::respond(fn () => api_front_page());
    }

    /**
     * One function's documentation, with an explorer that calls it.
     */
    public function docs(string $method): Response {
        return LegacyApi::respond(fn () => api_documentation($method));
    }

    /**
     * A call to one function, with a key AuthenticateApiKey has checked.
     */
    public function call(Request $request, string $method): Response {
        return LegacyApi::respond(fn () => api_call($method, $request->attributes->get('apiKey')->api_key));
    }

}
