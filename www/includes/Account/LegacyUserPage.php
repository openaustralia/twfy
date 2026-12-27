<?php

namespace OpenAustralia\TWFY\Account;

/**
 * Where the old /user/ address sends someone whose details, or another user's, it once showed.
 *
 * Joining is still at /user/. Nobody's details are public.
 */
class LegacyUserPage {

    /**
     * The path, under the site's root, of the page that replaced what the "pg" and "u" variables asked for.
     */
    public static function destination(string $pg, mixed $u = ''): string {
        if ($pg === 'editother' && is_string($u) && ctype_digit($u)) {
            return 'admin/user.php?u=' . $u;
        }
        return in_array($pg, ['edit', 'editother'], true) ? 'account/edit/' : 'account/';
    }

}
