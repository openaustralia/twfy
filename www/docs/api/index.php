<?php

/**
 * @file
 * The API, for servers whose Apache rules still send /api here rather than to Laravel.
 */

include_once __DIR__ . '/../../includes/easyparliament/init.php';
include_once __DIR__ . '/../../includes/postcode.php';
include_once __DIR__ . '/api_functions.php';
include_once __DIR__ . '/api_dispatch.php';

api_dispatch();
