<?php

/**
 * @file
 * Where the old /user/ address sends people to their details, or another user's.
 */

use OpenAustralia\TWFY\Account\LegacyUserPage;

describe('LegacyUserPage::destination()', function () {
    it('sends people to the new page', function (string $pg, string $expected) {
        expect(LegacyUserPage::destination($pg))->toBe($expected);
    })->with([
        'no pg' => ['', 'account/'],
        'edit' => ['edit', 'account/edit/'],
        'editother with no id' => ['editother', 'account/edit/'],
        'anything else' => ['anything', 'account/'],
    ]);

    it('sends administrators to the user', function (string $u, string $expected) {
        expect(LegacyUserPage::destination('editother', $u))->toBe($expected);
    })->with([
        'an id' => ['42', 'admin/user.php?u=42'],
        'not an id' => ['4x', 'account/edit/'],
    ]);
});
