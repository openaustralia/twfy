<?php

namespace OpenAustralia\TWFY\Http\Controllers;

use Illuminate\Http\Response;
use OpenAustralia\TWFY\Http\LegacyResponse;

/**
 * The API, its front page and its documentation, answered by the legacy API code in www/docs/api.
 */
class ApiController {

    /**
     * The API's front page.
     */
    public function front(): Response {
        return $this->dispatch([]);
    }

    /**
     * One function's documentation and explorer.
     */
    public function docs(string $method): Response {
        return $this->dispatch(['docs' => '1', 'method' => $method]);
    }

    /**
     * A call to one function.
     */
    public function call(string $method): Response {
        return $this->dispatch(['method' => $method]);
    }

    /**
     * The legacy code's answer, given the variables Apache's rewrite rules used to add.
     *
     * @param array<string, string> $vars
     *   The variables. As with a rewrite rule's QSA flag, one the request sends itself wins.
     */
    private function dispatch(array $vars): Response {
        $api = dirname(__DIR__, 3) . '/docs/api';
        require_once dirname(__DIR__, 2) . '/postcode.php';
        require_once "$api/api_functions.php";
        require_once "$api/api_dispatch.php";
        $_GET = array_merge($vars, $_GET);

        return LegacyResponse::capture(fn () => api_dispatch());
    }

}
