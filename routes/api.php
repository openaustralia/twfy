<?php

/**
 * @file
 * The API's routes, which Laravel puts under /api. The legacy code in www/docs/api answers them.
 *
 * /api/key is still www/docs/api/key.php.
 */

use Illuminate\Support\Facades\Route;
use OpenAustralia\TWFY\Http\Controllers\ApiController;
use OpenAustralia\TWFY\Http\Middleware\AuthenticateApiKey;

Route::name('api.')->group(function (): void {
    Route::get('/', [ApiController::class, 'index'])->name('index');
    Route::redirect('/docs', '/api')->name('docs.index');
    Route::get('/docs/{method}', [ApiController::class, 'docs'])->name('docs');
    Route::match(['GET', 'POST'], '/{method}', [ApiController::class, 'call'])
      ->where('method', 'get.*')
      ->middleware(AuthenticateApiKey::class)
      ->name('call');
});
