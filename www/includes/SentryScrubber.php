<?php

/**
 * @file
 * The canonical OAF Sentry event scrubber (see wiki page operations/monitoring in the
 * infrastructure repo; change it there first, then update every copy).
 * Lives in its own file, like SentryBrowserScript.php, so tests can require
 * it without loading utility.php.
 */

use Sentry\Event;

/**
 * The data_collection option for \Sentry\init(). Anything left out of this list
 * takes the SDK's default, which is to collect it.
 *
 * IP addresses, request headers and query strings are kept for debugging.
 * Function arguments are off because sentry_scrub_event() does not scrub stack
 * frames.
 *
 * @return array<string, mixed>
 */
function sentry_data_collection(): array
{
    return [
        'user_info' => true,
        'cookies' => ['mode' => 'off'],
        'http_bodies' => [],
        'database_query_data' => false,
        'queues' => false,
        'gen_ai' => ['inputs' => false, 'outputs' => false],
        'stack_frame_variables' => false,
    ];
}

/**
 * Removes credentials and email-address-shaped strings from a Sentry event.
 *
 * Drops request cookies and the Cookie, Set-Cookie and Authorization
 * headers, because the login cookies (oa_session, remember_web_*, and the old epuser_id) are bearer tokens. Scrubs
 * email addresses from breadcrumb messages and metadata, plus request query
 * strings, headers and bodies, in line with the Australian Privacy
 * Principles. Used as the before_send and before_send_transaction callback.
 */
function sentry_scrub_event(Event $event): Event
{
    $pattern = '/[A-Za-z0-9._%+-]+@[A-Za-z0-9.-]+\.[A-Za-z]{2,}/';
    $scrub = function ($value) use (&$scrub, $pattern) {
        if (is_string($value)) {
            return preg_replace($pattern, '[FILTERED]', $value);
        }
        if (is_array($value)) {
            return array_map($scrub, $value);
        }

        return $value;
    };

    $breadcrumbs = [];
    foreach ($event->getBreadcrumbs() as $crumb) {
        if ($crumb->getMessage() !== null) {
            $crumb = $crumb->withMessage($scrub($crumb->getMessage()));
        }
        foreach ($crumb->getMetadata() as $name => $value) {
            $crumb = $crumb->withMetadata($name, $scrub($value));
        }
        $breadcrumbs[] = $crumb;
    }
    $event->setBreadcrumb($breadcrumbs);

    $request = $event->getRequest();
    unset($request['cookies']);
    foreach (array_keys($request['headers'] ?? []) as $name) {
        if (in_array(strtolower((string) $name), ['cookie', 'set-cookie', 'authorization'], true)) {
            unset($request['headers'][$name]);
        }
    }
    foreach (['query_string', 'headers', 'data'] as $field) {
        if (array_key_exists($field, $request)) {
            $request[$field] = $scrub($request[$field]);
        }
    }
    $event->setRequest($request);

    return $event;
}
