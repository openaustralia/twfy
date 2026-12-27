<?php

/**
 * @file
 * Where Blade finds its views and keeps them compiled.
 */

return [

    'paths' => [dirname(__DIR__) . '/www/resources/views'],

    // Apache can't write into a release, so on the server Capistrano links this to a folder in shared/.
    'compiled' => dirname(__DIR__) . '/storage/framework/views',

];
