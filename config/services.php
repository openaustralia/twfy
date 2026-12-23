<?php

/**
 * @file
 * Outside services the site talks to. conf/general can override the Postal key set address.
 */

return [

    'postal' => [
        // Where Postal publishes the keys it signs webhooks with.
        'jwks_url' => defined('POSTAL_JWKS_URL') ? POSTAL_JWKS_URL : 'https://postal.oaf.org.au/.well-known/jwks.json',

        // Seconds to wait for the keys. Postal gives up on a webhook after 5 seconds, and the fetch runs inline in that
        // request, so a slower one is no use.
        'timeout' => 2,

        // Seconds to keep the keys. Long enough that a burst of webhooks doesn't mean a fetch each, short enough that a
        // rotation on the Postal server is picked up within the retries Postal gives up after (about 36 minutes).
        'cache_ttl' => 900,

        // Seconds to remember a failed fetch, so an outage can't turn into one outbound request per inbound webhook on
        // an endpoint anyone can post to. Postal's first retry comes after this.
        'failure_ttl' => 60,

        // The fewest seconds between refetches after a signature failed against the cached keys, so a flood of bad
        // signatures can't become a flood of fetches.
        'refresh_interval' => 60,
    ],

];
