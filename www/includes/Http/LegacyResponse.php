<?php

namespace OpenAustralia\TWFY\Http;

use Illuminate\Http\Response;

/**
 * What legacy code prints, with the headers and status it sets, as a Laravel response.
 */
final class LegacyResponse {

    /**
     * Runs the code and returns what it printed.
     *
     * Headers the code sets move into the response, so Laravel's defaults don't replace them when it is sent.
     */
    public static function capture(\Closure $print): Response {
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

}
