<?php

/**
 * @file
 * Hands Postal's delivery webhooks to Laravel. The web server maps /postal/event to this file without a trailing
 * slash, so a POST isn't redirected and its body lost.
 */

include __DIR__ . '/../laravel.php'; // phpcs:ignore Drupal.Commenting.PostStatementComment -- NOSONAR: runs inline, not a library
