<?php

namespace OpenAustralia\TWFY;

use GuzzleHttp\Client;
use Illuminate\Support\ServiceProvider;

/**
 * Builds the handler for Postal's delivery webhooks.
 */
class PostalServiceProvider extends ServiceProvider {

    /**
     * Checks signatures against the keys Postal publishes: the production Postal server's, unless conf/general sets
     * POSTAL_JWKS_URL.
     */
    public function register(): void {
        $this->app->bind(PostalWebhook::class, function (): PostalWebhook {
            $jwks_url = defined('POSTAL_JWKS_URL') ? POSTAL_JWKS_URL : 'https://postal.oaf.org.au/.well-known/jwks.json';
            $uid = function_exists('posix_geteuid') ? posix_geteuid() : getmyuid();
            $signing_keys = new PostalSigningKeys(new Client(), $jwks_url, PostalSigningKeys::cachePath(sys_get_temp_dir(), $uid));

            return new PostalWebhook([$signing_keys, 'pems']);
        });
    }

}
