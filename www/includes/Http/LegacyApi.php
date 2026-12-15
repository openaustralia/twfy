<?php

namespace OpenAustralia\TWFY\Http;

use Illuminate\Http\Response;

/**
 * The legacy API code in www/docs/api, answering a request Laravel routed.
 */
final class LegacyApi {

    /**
     * What the legacy code prints, with the headers and status it sets, as a response.
     *
     * Headers it sets move into the response, so Laravel's defaults don't replace them when it is sent.
     */
    public static function respond(\Closure $print): Response {
        self::load();

        $before = headers_list();
        $level = ob_get_level();
        ob_start();
        try {
            $print();
        }
        finally {
            // The legacy page layout opens buffers of its own.
            while (ob_get_level() > $level + 1) {
                ob_end_flush();
            }
            $body = (string) ob_get_clean();
        }

        $headers = [];
        foreach (array_diff(headers_list(), $before) as $line) {
            [$name, $value] = array_map('trim', explode(':', $line, 2));
            $headers[$name][] = $value;
            header_remove($name);
        }

        return new Response($body, http_response_code() ?: 200, $headers);
    }

    /**
     * An API error, in the format the request asks for.
     */
    public static function error(string $message, int $status): Response {
        return self::respond(fn () => api_error($message, $status));
    }

    /**
     * Loads the API's functions.
     */
    private static function load(): void {
        $www = dirname(__DIR__, 2);
        require_once "$www/includes/postcode.php";
        require_once "$www/docs/api/api_functions.php";
        require_once "$www/docs/api/api_dispatch.php";
    }

}
