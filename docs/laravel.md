# Laravel in twfy: sign-in, accounts and admin pages

Read this when you work on sign-in, password reset, `/account`, `THEUSER` or the admin pages. The wiring, the Apache
route list and the Docker bind-mount gotcha are in [`AGENTS.md`](../AGENTS.md). Background:
[ADR 0002](adr/0002-laravel-auth-replaces-homegrown-sign-in.md).

## Sign-in and password reset

Sign-in and password reset are Laravel's (Fortify). `www/docs/laravel.php` loads the legacy bootstrap first so
`LoginPage` and `PasswordPages` (in `www/includes/Auth/`) can draw their pages with the legacy `$PAGE`. `bootstrap/app.php` draws
errors with `Http\ErrorPage`, which renders the `errors.page` Blade view between the legacy header and footer. A reset link is
emailed through the legacy `send_template_email()` (template `password_reset`), not Laravel's mail, so it keeps the
site's headers and Postal tags; `User::sendPasswordResetNotification()` does that. The form that asks for a link gives
the same answer for every address, and a reset signs the user out everywhere by deleting their `sessions` rows.
`Auth\Authenticator` checks the password, including the old md5-crypt (`$1$`) hashes, which it upgrades to bcrypt.
`THEUSER` reads who is signed in from Laravel's session or "remember me" cookie (`twfy_laravel_user()`), and
`twfy_laravel_with_session()` starts Laravel's session for a legacy page, and keeps flash data for Laravel's own request. Sessions and login throttling live in the
database, as Apache can't write into a release directory. The legacy `epuser_id` cookie is no longer read. Logout is
still the legacy GET page, and the login form still has no CSRF token; both change when CSRF reaches every form.

## Account pages

Someone's own details and alerts are at `/account` and `/account/edit` (`AccountController`, Blade views in
`www/resources/views/account/`, `Account\AlertListing` for the alerts), behind Laravel's `auth` middleware, with CSRF on
every form. Nobody's details are public, so there is no page about another user outside the admin section, where
`/admin/user.php?u=` shows one (`Admin\UserEditController`). The old `/user/` address joins people
(`?pg=join`, `JoinController`), sends `pg=editother` to that admin page, and sends everything else to `/account/`.
Someone who joins can't sign in until they follow the link emailed to them (`/U/<user_id>-<token>`,
`ConfirmAccountController`). The link asks first, as mail scanners follow links too, and works once: pressing the
button confirms the address and signs them in, and after that the link only leads to the login page.
Changing an email address waits for a link emailed to the new one (`Account\EmailChange`, `users.pending_email`):
the link is a signed, one-hour URL that holds a hash of the new address and works only for the signed-in user it is
for. Asking again replaces the waiting address, which stops the old link. Confirming moves the user's alerts to the
new address, signs every other browser out and tells the old address. Changing a password needs no current password;
it signs the other browsers out and emails a notice. Emails go through `User::sendTemplate()`, so they keep the site's
headers.

## Admin pages

Admin pages are Blade views and controller classes. A page file in `www/docs/admin/` only calls a controller
in `www/includes/Admin/` (extending `AdminController`), which fetches the data and returns a Blade view from
`www/resources/views/admin/`, drawn inside the legacy `$PAGE` layout. Blade's `{{ }}` escapes every value, so views
never build HTML from data; shared table parts are anonymous components in `www/resources/views/components/admin/`.
`Admin\Menu` lists the pages in each section: the drawer opens Home, Reports or Admin, and a section's pages are listed
beside each of them. A new page goes in there as well as in `metadata.php`.
`Http\ComponentServiceProvider` names every component in `components/*/`.
`config/view.php` compiles views into `storage/framework/views`. Apache can't write into a release, so Capistrano links
that folder to `shared/` (`linked_dirs` in the umbrella repo), which the infrastructure repo creates writable for `www-data`.
