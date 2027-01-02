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
use OpenAustralia\TWFY\Http\Controllers\AccountApiKeyController;
use OpenAustralia\TWFY\Http\Controllers\AccountController;
use OpenAustralia\TWFY\Http\Controllers\AlertController;
use OpenAustralia\TWFY\Http\Controllers\AlertLinkController;
use OpenAustralia\TWFY\Http\Controllers\ConfirmAccountController;
use OpenAustralia\TWFY\Http\Controllers\EmailChangeController;
use OpenAustralia\TWFY\Http\Controllers\FederalDebatesController;
use OpenAustralia\TWFY\Http\Controllers\FrontPageController;
use OpenAustralia\TWFY\Http\Controllers\HansardController;
use OpenAustralia\TWFY\Http\Controllers\JoinController;
use OpenAustralia\TWFY\Http\Controllers\MemberLookupController;
use OpenAustralia\TWFY\Http\Controllers\MpRssController;
use OpenAustralia\TWFY\Http\Controllers\OldSpeechLinkController;
use OpenAustralia\TWFY\Http\Controllers\PostalWebhookController;
use OpenAustralia\TWFY\Http\Controllers\RepresentativeController;
use OpenAustralia\TWFY\Http\Controllers\SearchController;
use OpenAustralia\TWFY\Http\Controllers\SenatorController;
use OpenAustralia\TWFY\Http\Controllers\StateDebatesController;
use OpenAustralia\TWFY\Http\Controllers\StateMemberController;
use OpenAustralia\TWFY\Http\Controllers\StatesController;
use OpenAustralia\TWFY\Http\Controllers\UserPagesController;
use OpenAustralia\TWFY\Http\Middleware\BindRouteParameters;
use OpenAustralia\TWFY\Http\Middleware\EnsureFeatureEnabled;
use OpenAustralia\TWFY\Parliament\Person;
use OpenAustralia\TWFY\Parliament\StateChamber;
use OpenAustralia\TWFY\States\StateMembers;

// What an address names, as the State parliaments pages want it. A parliament not loaded yet, or a chamber, a date or a
// member that doesn't exist, answers 404. The parliament is {parliament}, as the Senator pages already use {state}.
Route::bind('parliament', function (string $slug, $route): State {
    $state = State::tryFrom($slug);
    abort_unless($state?->isLoaded(), 404);
    if (! $state->hasDebates()) {
        abort_unless($route->named('states.members', 'states.member'), 404);
    }

    return $state;
});
Route::bind('chamber', fn (string $slug, $route): StateChamber => State::tryFrom((string) $route->originalParameter('parliament'))?->chamber($slug) ?? abort(404));
Route::bind('date', function (string $value): Carbon {
    $date = Carbon::createFromFormat('!Y-m-d', $value);

    return $date && $date->format('Y-m-d') === $value ? $date : abort(404);
});
// A state's member number is a few digits. Anything longer is no member, and would overflow an integer.
Route::pattern('stateMember', '[0-9]{1,8}');
Route::bind('stateMember', function (string $id, $route): Person {
    $state = State::tryFrom((string) $route->originalParameter('parliament'));
    $personId = $state?->isLoaded() ? StateMembers::storedPersonId($state, (int) $id) : null;

    return ($personId === null ? null : Person::find($personId)?->inParliament($state)) ?? abort(404);
});

// Public pages skip the web group, so reading one starts no session. init.php already knows who is signed in.
Route::withoutMiddleware('web')->group(function (): void {
    Route::get('/{file?}', FrontPageController::class)->where('file', 'index\.php')->name('front');
    Route::get('/mps', [RepresentativeController::class, 'index'])->name('representatives.index');
    Route::get('/senators', [SenatorController::class, 'index'])->name('senators.index');
    Route::get('/hansard/{file?}', [HansardController::class, 'year'])->where('file', 'index\.php')->name('hansard');
    Route::get('/search/{file?}', [SearchController::class, 'index'])->where('file', 'index\.php')->name('search');
    Route::get('/search/rss/{file?}', [SearchController::class, 'feed'])->where('file', 'index\.php')->name('search.feed');
    // debates/index.php and the like include laravel.php, so these need no Apache rule.
    Route::get('/debates/{file?}', [FederalDebatesController::class, 'representatives'])->where('file', 'index\.php')->name('debates.representatives');
    Route::get('/senate/{file?}', [FederalDebatesController::class, 'senate'])->where('file', 'index\.php')->name('debates.senate');
    // The links in alert emails. Each alert's token allows the change, so these need no session or CSRF token.
    // Each alert/<action>/index.php includes laravel.php, and Apache's /A/ and /D/ short links keep their own address.
    foreach (['confirm', 'delete', 'undelete', 'unsubscribe'] as $action) {
        Route::get("/alert/$action/{file?}", [AlertLinkController::class, 'ask'])->where('file', 'index\.php')->defaults('action', $action)->name("alert.$action");
        Route::post("/alert/$action/{file?}", [AlertLinkController::class, 'act'])->where('file', 'index\.php')->defaults('action', $action)->name("alert.$action.act");
    }
    Route::get('/A/{token}', [AlertLinkController::class, 'ask'])->defaults('action', 'confirm')->name('alert.confirm.short');
    Route::get('/D/{token}', [AlertLinkController::class, 'ask'])->defaults('action', 'delete')->name('alert.delete.short');
    // What is left of the old /user/ pages. Each user/<page>/index.php includes laravel.php.
    Route::get('/user/changepc/{file?}', [UserPagesController::class, 'changePostcode'])->where('file', 'index\.php')->name('user.changepc');
    Route::get('/user/prompt/{file?}', [UserPagesController::class, 'prompt'])->where('file', 'index\.php')->name('user.prompt');
    Route::get('/debate/{file?}', OldSpeechLinkController::class)->where('file', 'index\.php')->name('debate.old');
    Route::get('/rss/{file?}', MpRssController::class)->where('file', 'index\.php')->name('rss.mp');
    // Postal signs its requests, so this needs no CSRF token, which the web group would ask for.
    Route::post('/postal/event', PostalWebhookController::class)->name('postal.event');
    Route::get('/mp', MemberLookupController::class)->name('representatives.lookup');
    Route::get('/senator', MemberLookupController::class)->name('senators.lookup');
    // Old bookmarks name the file that once answered. These come first, so the file isn't read as someone's name.
    $oldFiles = 'index\.php|mobile\.php';
    Route::get('/mp/{file}', MemberLookupController::class)->where('file', $oldFiles)->name('representatives.file');
    Route::get('/senator/{file}', MemberLookupController::class)->where('file', $oldFiles)->name('senators.file');
    Route::get('/mp/{name}/{electorate?}', [RepresentativeController::class, 'show'])->name('representatives.show');
    Route::get('/senator/{name}/{state?}', [SenatorController::class, 'show'])->name('senators.show');
    // Not ready for everyone yet: only people with the feature turned on can see these.
    Route::middleware([EnsureFeatureEnabled::class.':'.UserFeatures::STATE_PARLIAMENTS, BindRouteParameters::class])->group(function (): void {
        Route::get('/states', [StatesController::class, 'index'])->name('states.index');
        Route::get('/states/{parliament}/members/{stateMember}', [StateMemberController::class, 'show'])->name('states.member');
        Route::get('/states/{parliament}/members/{stateMember}/feed', [StateMemberController::class, 'feed'])->name('states.member.feed');
        // Old addresses, which go to the year of sitting days.
        Route::get('/states/{parliament}/debates', [StateDebatesController::class, 'index'])->name('states.parliament-debates');
        Route::get('/states/{parliament}/{chamber}', [StateDebatesController::class, 'index'])->name('states.debates');
        Route::get('/states/{parliament}/{chamber}/members', [StateMemberController::class, 'index'])->name('states.members');
        Route::get('/states/{parliament}/{chamber}/{date}', [StateDebatesController::class, 'show'])
            ->where('date', '\d{4}-\d{2}-\d{2}')
            ->name('states.show');
        Route::get('/states/{parliament}/{chamber}/{date}/{topic}', [StateDebatesController::class, 'topic'])
            ->where('date', '\d{4}-\d{2}-\d{2}')
            ->whereNumber('topic')
            ->name('states.topic');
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

// Asking for an email alert. The form needs the web group's session for its CSRF token. alert/index.php includes
// laravel.php, so these need no Apache rule. Posting sends a confirmation email, so it is rate limited.
Route::get('/alert/{file?}', [AlertController::class, 'create'])->where('file', 'index\.php')->name('alert.create');
Route::post('/alert/{file?}', [AlertController::class, 'store'])->where('file', 'index\.php')->middleware('throttle:10,1')->name('alert.store');

// Joining, and the link that confirms a new account. The forms need the session for their CSRF token. Each
// user/<page>/index.php includes laravel.php, and Apache's /U/ short link keeps its own address.
Route::get('/user/{file?}', [JoinController::class, 'create'])->where('file', 'index\.php')->name('join');
Route::post('/user/{file?}', [JoinController::class, 'store'])->where('file', 'index\.php')->middleware('throttle:10,1,join')->name('join.store');
Route::get('/user/confirm/{file?}', [ConfirmAccountController::class, 'ask'])->where('file', 'index\.php')->name('user.confirm');
Route::post('/user/confirm/{file?}', [ConfirmAccountController::class, 'act'])->where('file', 'index\.php')->middleware('throttle:10,1,confirm')->name('user.confirm.act');
// Tokens from before 2026 can hold a slash.
Route::get('/U/{token}', [ConfirmAccountController::class, 'ask'])->where('token', '.+')->name('user.confirm.short');

// Someone's own details and alerts. Only they can see them, and nobody's details are public.
// Signing out needs the session. The legacy menu's link is a GET, so this stays one until that menu is Blade.
Route::get('/user/logout/{file?}', [UserPagesController::class, 'logout'])->where('file', 'index\.php')->name('user.logout');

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
    Route::get('/api-keys', [AccountApiKeyController::class, 'index'])->name('api-keys.index');
    Route::post('/api-keys', [AccountApiKeyController::class, 'store'])->name('api-keys.store');
    Route::get('/api-keys/{apiKey}', [AccountApiKeyController::class, 'edit'])->whereNumber('apiKey')->name('api-keys.edit');
    Route::put('/api-keys/{apiKey}', [AccountApiKeyController::class, 'update'])->whereNumber('apiKey')->name('api-keys.update');
    Route::delete('/api-keys/{apiKey}', [AccountApiKeyController::class, 'destroy'])->whereNumber('apiKey')->name('api-keys.destroy');
});
