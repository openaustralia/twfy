<?php

namespace OpenAustralia\TWFY\Http\Controllers;

use GuzzleHttp\Client;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use OpenAustralia\TWFY\PostalSigningKeys;
use OpenAustralia\TWFY\PostalWebhook;

/**
 * Receives Postal's signed delivery webhooks at /postal/event, the same path Planning Alerts uses, and suppresses
 * alert emails to addresses that have hard-bounced.
 *
 * Postal signs each request, so the route skips the web group and with it the CSRF check.
 */
class PostalWebhookController {

    /**
     * Answers with the status PostalWebhook::handle() gives, and no body.
     */
    public function __invoke(Request $request): Response {
        $webhook = app()->bound(PostalWebhook::class) ? app(PostalWebhook::class) : self::webhook();

        return response('', $webhook->handle($request->getContent(), $request->header('X-Postal-Signature-256')));
    }

    /**
     * The handler, checking signatures against the keys Postal publishes: the production Postal server's, unless
     * conf/general sets POSTAL_JWKS_URL.
     */
    private static function webhook(): PostalWebhook {
        $jwks_url = defined('POSTAL_JWKS_URL') ? POSTAL_JWKS_URL : 'https://postal.oaf.org.au/.well-known/jwks.json';
        $uid = function_exists('posix_geteuid') ? posix_geteuid() : getmyuid();
        $signing_keys = new PostalSigningKeys(new Client(), $jwks_url, PostalSigningKeys::cachePath(sys_get_temp_dir(), $uid));

        return new PostalWebhook([$signing_keys, 'pems']);
    }

}
