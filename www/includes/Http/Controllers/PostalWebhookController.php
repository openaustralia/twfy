<?php

namespace OpenAustralia\TWFY\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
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
    public function __invoke(Request $request, PostalWebhook $webhook): Response {
        return response('', $webhook->handle($request->getContent(), $request->header('X-Postal-Signature-256')));
    }

}
