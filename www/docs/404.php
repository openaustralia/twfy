<?php

/**
 * @file
 * Apache's not found page, set by ErrorDocument. Laravel finds no route for the address, so it answers with its own
 * not found page.
 */

include __DIR__ . '/laravel.php'; // phpcs:ignore Drupal.Commenting.PostStatementComment -- NOSONAR: runs inline, not a library
