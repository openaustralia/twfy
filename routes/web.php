<?php

/**
 * @file
 * Laravel's web routes. Apache sends each address here through www/docs/laravel.php. Fortify adds the sign-in routes.
 */

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Route;
use OpenAustralia\TWFY\Enums\State;
use OpenAustralia\TWFY\Features\UserFeatures;
use OpenAustralia\TWFY\Http\Controllers\AccountAlertController;
use OpenAustralia\TWFY\Http\Controllers\AccountController;
use OpenAustralia\TWFY\Http\Controllers\EmailChangeController;
use OpenAustralia\TWFY\Http\Controllers\MemberLookupController;
use OpenAustralia\TWFY\Http\Controllers\NswDebatesController;
use OpenAustralia\TWFY\Http\Controllers\NswMemberController;
use OpenAustralia\TWFY\Http\Controllers\RepresentativeController;
use OpenAustralia\TWFY\Http\Controllers\SenatorController;
use OpenAustralia\TWFY\Http\Controllers\StatesController;
use OpenAustralia\TWFY\Http\Middleware\BindRouteParameters;
use OpenAustralia\TWFY\Http\Middleware\EnsureFeatureEnabled;
use OpenAustralia\TWFY\NswImport\NswChamber;
use OpenAustralia\TWFY\NswImport\NswMembers;
use OpenAustralia\TWFY\Parliament\Person;

// What an address names, as the pages about NSW want it. A chamber, a date or a member that doesn't exist answers 404.
Route::bind('chamber', fn (string $slug): NswChamber => NswChamber::tryFromSlug($slug) ?? abort(404));
Route::bind('date', function (string $value): Carbon {
    $date = Carbon::createFromFormat('!Y-m-d', $value);

    return $date && $date->format('Y-m-d') === $value ? $date : abort(404);
});
// A NSW ID is a few digits. Anything longer is no member, and would overflow an integer.
Route::pattern('nswMember', '[0-9]{1,8}');
Route::bind('nswMember', function (string $id): Person {
    $personId = NswMembers::storedPersonId((int) $id);

    return ($personId === null ? null : Person::find($personId)?->inParliament(State::NewSouthWales)) ?? abort(404);
});

// Public pages skip the web group, so reading one starts no session. init.php already knows who is signed in.
Route::withoutMiddleware('web')->group(function (): void {
    Route::get('/mps', [RepresentativeController::class, 'index'])->name('representatives.index');
    Route::get('/senators', [SenatorController::class, 'index'])->name('senators.index');
    Route::get('/mp', MemberLookupController::class)->name('representatives.lookup');
    Route::get('/senator', MemberLookupController::class)->name('senators.lookup');
    // Old bookmarks name the file that once answered. These come first, so the file isn't read as someone's name.
    $oldFiles = 'index\.php|mobile\.php';
    Route::get('/mp/{file}', MemberLookupController::class)->where('file', $oldFiles)->name('representatives.file');
    Route::get('/senator/{file}', MemberLookupController::class)->where('file', $oldFiles)->name('senators.file');
    Route::get('/mp/{name}/{electorate?}', [RepresentativeController::class, 'show'])->name('representatives.show');
    Route::get('/senator/{name}/{state?}', [SenatorController::class, 'show'])->name('senators.show');
    // Not ready for everyone yet: only people with the feature turned on can see these.
    Route::middleware([EnsureFeatureEnabled::class . ':' . UserFeatures::STATE_PARLIAMENTS, BindRouteParameters::class])->group(function (): void {
        Route::get('/states', [StatesController::class, 'index'])->name('states.index');
        Route::get('/states/nsw/members/{nswMember}', [NswMemberController::class, 'show'])->name('states.nsw.member');
        Route::get('/states/nsw/members/{nswMember}/feed', [NswMemberController::class, 'feed'])->name('states.nsw.member.feed');
        Route::get('/states/nsw/{chamber}', [NswDebatesController::class, 'index'])->name('states.nsw.debates');
        Route::get('/states/nsw/{chamber}/members', [NswMemberController::class, 'index'])->name('states.nsw.members');
        Route::get('/states/nsw/{chamber}/{date}', [NswDebatesController::class, 'show'])
          ->where('date', '\d{4}-\d{2}-\d{2}')
          ->name('states.nsw.show');
        Route::get('/states/nsw/{chamber}/{date}/{topic}', [NswDebatesController::class, 'topic'])
          ->where('date', '\d{4}-\d{2}-\d{2}')
          ->whereNumber('topic')
          ->name('states.nsw.topic');
    });
    // The help pages. They are static words, so a route and a view each, with the legacy page key that sets the title
    // and menu. Old bookmarks and production's phone rewrite name the file that once answered, so those load too.
    Route::view('/help/{file?}', 'help.index', ['page' => 'help'])->where('file', $oldFiles)->name('help');
    Route::view('/help/linktous/{file?}', 'help.linktous', ['page' => 'linktous'])->where('file', 'index\.php')->name('help.linktous');
    Route::view('/about/{file?}', 'help.about', ['page' => 'about'])->where('file', 'index\.php')->name('about');
    Route::view('/contact/{file?}', 'help.contact', ['page' => 'contact'])->where('file', 'index\.php')->name('contact');
    Route::view('/getinvolved/{file?}', 'help.getinvolved', ['page' => 'getinvolved'])->where('file', 'index\.php')->name('getinvolved');
    Route::view('/houserules/{file?}', 'help.houserules', ['page' => 'houserules'])->where('file', 'index\.php')->name('houserules');
    Route::view('/privacy/{file?}', 'help.privacy', ['page' => 'privacy'])->where('file', 'index\.php')->name('privacy');
});

// Someone's own details and alerts. Only they can see them, and nobody's details are public.
Route::middleware('auth')->prefix('account')->name('account.')->group(function (): void {
    Route::get('/', [AccountController::class, 'show'])->name('show');
    Route::get('/edit', [AccountController::class, 'edit'])->name('edit');
    Route::put('/', [AccountController::class, 'update'])->name('update');
    // The link in the email to the new address, which signed-out people sign in to follow.
    Route::get('/email/confirm/{user}/{hash}', [EmailChangeController::class, 'confirm'])
      ->middleware(['signed', 'throttle:6,1'])
      ->whereNumber('user')
      ->name('email.confirm');
    Route::post('/email/resend', [EmailChangeController::class, 'resend'])->name('email.resend');
    Route::delete('/email', [EmailChangeController::class, 'cancel'])->name('email.cancel');
    Route::delete('/alerts/{alert}', [AccountAlertController::class, 'destroy'])->whereNumber('alert')->name('alerts.destroy');
    Route::put('/alerts/{alert}', [AccountAlertController::class, 'restore'])->whereNumber('alert')->name('alerts.restore');
});
