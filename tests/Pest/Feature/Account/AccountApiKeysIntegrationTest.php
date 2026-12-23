<?php

/**
 * @file
 * Someone's own API keys at /account/api-keys: seeing, making, renaming and deleting them. Uses fictional users and
 * keys.
 */

require_once __DIR__ . '/../../../bootstrap.php';
require_once __DIR__ . '/../../Support/AccountRequests.php';
require_once __DIR__ . '/../../Support/MemberPageStubs.php';

use Illuminate\Support\Facades\DB;
use OpenAustralia\TWFY\Models\ApiKey;
use OpenAustralia\TWFY\Models\ApiStat;
use OpenAustralia\TWFY\Models\User;

uses(TransactionalTestCase::class);

defined('WEBPATH') || define('WEBPATH', '/');

/**
 * A key as the old /api/key page made them: no name and no expiry.
 */
function apikeyspec_old_key(User $user, string $key, array $changes = []): ApiKey {
    return ApiKey::create($changes + [
        'user_id' => $user->user_id,
        'api_key' => $key,
        'commercial' => 0,
        'created' => '2020-03-04 05:06:07',
        'reason' => 'A school project',
    ])->refresh();
}

/**
 * Logs a call with a key, the given number of days ago by the database clock.
 */
function apikeyspec_call(string $key, int $daysAgo): void {
    ApiStat::create([
        'api_key' => $key,
        'ip_address' => '192.0.2.10',
        'query_time' => DB::raw("NOW() - INTERVAL $daysAgo DAY - INTERVAL 1 MINUTE"),
        'query' => '/api/getDebates?type=senate',
    ]);
}

beforeEach(function () {
    MemberPageStubs::bind();

    $this->user = User::create(['firstname' => 'Pat', 'lastname' => 'Apikeyspec', 'email' => 'pat.apikeyspec@example.test', 'password' => 'stored-hash', 'confirmed' => true]);
    $this->other = User::create(['firstname' => 'Sam', 'lastname' => 'Apikeyspec', 'email' => 'sam.apikeyspec@example.test', 'password' => 'stored-hash', 'confirmed' => true]);
    $this->session = AccountRequests::signIn($this->user);
    $this->page = fn () => AccountRequests::send('GET', '/account/api-keys', [], $this->session)->getContent();
    $this->form = fn (array $changes = []) => $changes + ['name' => 'Bus stop app', 'expires_in' => '90', 'commercial' => '0', 'reason' => 'Showing speeches on a phone.'];
    $this->make = fn (array $changes = []) => AccountRequests::send('POST', '/account/api-keys', ($this->form)($changes), $this->session);
    $this->made = fn () => $this->user->apiKeys()->get();
});

afterEach(function () {
    MemberPageStubs::restoreVisitor();
    laravel_spec_new_request();
});

describe('GET /account/api-keys', function () {
    describe('for someone signed out', function () {
        it('sends them to sign in', function () {
            expect(AccountRequests::send('GET', '/account/api-keys')->headers->get('Location'))->toEndWith('/user/login?ret=%2Faccount%2Fapi-keys');
        });
    });

    describe('without keys', function () {
        it('says there are none', function () {
            expect(($this->page)())->toContain("You don't have any API keys yet");
        });
    });

    describe('with an old key', function () {
        beforeEach(function () {
            apikeyspec_old_key($this->user, 'apikeyspecOLDaaaaaaaaaaa');
        });

        it('shows the key', function () {
            expect(($this->page)())->toContain('apikeyspecOLDaaaaaaaaaaa');
        });

        it('calls it unnamed', function () {
            expect(($this->page)())->toContain('Unnamed key');
        });

        it('says it never expires', function () {
            expect(($this->page)())->toContain('Never expires');
        });

        it('says when it was made', function () {
            expect(($this->page)())->toContain('made on <time datetime="2020-03-04">4 March 2020</time>');
        });
    });

    describe('with an old key of unrecorded use', function () {
        it('says so', function () {
            apikeyspec_old_key($this->user, 'apikeyspecNOUSEaaaaaaaaa', ['commercial' => -1]);

            expect(($this->page)())->toContain('Use not recorded');
        });
    });

    describe('with a named key', function () {
        it('shows the name', function () {
            apikeyspec_old_key($this->user, 'apikeyspecNAMEDaaaaaaaaa', ['name' => 'Bus <stop> app']);

            expect(($this->page)())->toContain('Bus &lt;stop&gt; app');
        });
    });

    describe('with an expired key', function () {
        it('says it has expired', function () {
            apikeyspec_old_key($this->user, 'apikeyspecEXPIREDaaaaaaa', ['expires_at' => '2021-01-02 03:04:05']);

            expect(($this->page)())->toContain('Expired on');
        });
    });

    describe('with someone else\'s key', function () {
        it('leaves it out', function () {
            apikeyspec_old_key($this->other, 'apikeyspecOTHERaaaaaaaaa');

            expect(($this->page)())->not->toContain('apikeyspecOTHERaaaaaaaaa');
        });
    });

    describe('with a deleted key', function () {
        it('leaves it out', function () {
            apikeyspec_old_key($this->user, 'apikeyspecDELETEDaaaaaaa', ['deleted_at' => '2026-01-02 03:04:05']);

            expect(($this->page)())->not->toContain('apikeyspecDELETEDaaaaaaa');
        });
    });

    describe('with calls', function () {
        beforeEach(function () {
            apikeyspec_old_key($this->user, 'apikeyspecUSEDaaaaaaaaaa');
            foreach ([0, 3, 3, 20, 20, 20, 60, 60, 60, 60] as $daysAgo) {
                apikeyspec_call('apikeyspecUSEDaaaaaaaaaa', $daysAgo);
            }
            $this->usage = fn (string $label) => preg_match('#<dt[^>]*>' . $label . '</dt>\s*<dd[^>]*>([\d,]+)</dd>#', ($this->page)(), $m) ? $m[1] : null;
        });

        it('counts the last 24 hours', function () {
            expect(($this->usage)('Last 24 hours'))->toBe('1');
        });

        it('counts the last week', function () {
            expect(($this->usage)('Last week'))->toBe('3');
        });

        it('counts the last month', function () {
            expect(($this->usage)('Last month'))->toBe('6');
        });

        it('counts all time', function () {
            expect(($this->usage)('All time'))->toBe('10');
        });
    });

    describe('with calls in other capitals', function () {
        it('counts them', function () {
            apikeyspec_old_key($this->user, 'apikeyspecCASEaaaaaaaaaa');
            apikeyspec_call('APIKEYSPECCASEAAAAAAAAAA', 0);

            expect(preg_match('#All time</dt>\s*<dd[^>]*>1</dd>#', ($this->page)()))->toBe(1);
        });
    });
});

describe('POST /account/api-keys', function () {
    describe('with a good form', function () {
        it('goes back to the keys', function () {
            expect(($this->make)()->headers->get('Location'))->toEndWith('/account/api-keys');
        });

        it('makes one key', function () {
            ($this->make)();

            expect(($this->made)())->toHaveCount(1);
        });

        it('names it', function () {
            ($this->make)();

            expect(($this->made)()->first()->name)->toBe('Bus stop app');
        });

        it('makes a 24 character key', function () {
            ($this->make)();

            expect(($this->made)()->first()->api_key)->toMatch('/^[A-Za-z0-9]{24}$/');
        });

        it('sets the expiry', function (string $days) {
            ($this->make)(['expires_in' => $days]);

            expect((int) DB::selectOne('SELECT DATEDIFF(expires_at, created) AS days FROM api_key WHERE user_id = ?', [$this->user->user_id])->days)->toBe((int) $days);
        })->with(['30', '90', '365']);

        it('keeps the use', function () {
            ($this->make)(['commercial' => '1']);

            expect(($this->made)()->first()->commercial)->toBeTrue();
        });

        it('keeps the reason', function () {
            ($this->make)();

            expect(($this->made)()->first()->reason)->toBe('Showing speeches on a phone.');
        });

        it('says when it expires', function () {
            ($this->make)();

            expect(($this->page)())->toContain('Your new key, Bus stop app, is ready. It expires on');
        });
    });

    describe('with a form that is not right', function () {
        it('makes no key', function (array $changes) {
            ($this->make)($changes);

            expect(($this->made)())->toHaveCount(0);
        })->with([
            'no name' => [['name' => '']],
            'a long name' => [['name' => str_repeat('a', 101)]],
            'no expiry' => [['expires_in' => '']],
            'no expiry it offers' => [['expires_in' => '10']],
            'never' => [['expires_in' => '0']],
            'no use' => [['commercial' => '']],
            'no reason' => [['reason' => '']],
        ]);

        it('says what to fix', function () {
            ($this->make)(['name' => '']);

            expect(($this->page)())->toContain('Give the key a name');
        });
    });

    describe('without the form\'s token', function () {
        it('is refused', function () {
            expect(AccountRequests::send('POST', '/account/api-keys', ($this->form)(), $this->session, withToken: false)->getStatusCode())->toBe(419);
        });

        it('makes no key', function () {
            AccountRequests::send('POST', '/account/api-keys', ($this->form)(), $this->session, withToken: false);

            expect(($this->made)())->toHaveCount(0);
        });
    });

    describe('with a GET', function () {
        it('makes no key', function () {
            AccountRequests::send('GET', '/account/api-keys?' . http_build_query(($this->form)()), [], $this->session);

            expect(($this->made)())->toHaveCount(0);
        });
    });
});

describe('GET /account/api-keys/{id}', function () {
    it('shows their own key', function () {
        $key = apikeyspec_old_key($this->user, 'apikeyspecMINEaaaaaaaaaa');

        expect(AccountRequests::send('GET', "/account/api-keys/{$key->id}", [], $this->session)->getStatusCode())->toBe(200);
    });

    it('is not found for someone else\'s', function () {
        $key = apikeyspec_old_key($this->other, 'apikeyspecOTHERaaaaaaaaa');

        expect(AccountRequests::send('GET', "/account/api-keys/{$key->id}", [], $this->session)->getStatusCode())->toBe(404);
    });

    it('is not found once deleted', function () {
        $key = apikeyspec_old_key($this->user, 'apikeyspecDELETEDaaaaaaa', ['deleted_at' => '2026-01-02 03:04:05']);

        expect(AccountRequests::send('GET', "/account/api-keys/{$key->id}", [], $this->session)->getStatusCode())->toBe(404);
    });
});

describe('PUT /account/api-keys/{id}', function () {
    beforeEach(function () {
        $this->key = apikeyspec_old_key($this->user, 'apikeyspecMINEaaaaaaaaaa');
        $this->rename = fn (string $name, ?ApiKey $key = null) => AccountRequests::send('PUT', '/account/api-keys/' . ($key ?? $this->key)->id, ['name' => $name], $this->session);
    });

    it('renames the key', function () {
        ($this->rename)('Ferry timetable');

        expect($this->key->fresh()->name)->toBe('Ferry timetable');
    });

    it('needs a name', function () {
        ($this->rename)('');

        expect($this->key->fresh()->name)->toBeNull();
    });

    it('goes back to the key with a problem', function () {
        expect(($this->rename)('')->headers->get('Location'))->toEndWith('/account/api-keys/' . $this->key->id);
    });

    it('leaves someone else\'s alone', function () {
        $theirs = apikeyspec_old_key($this->other, 'apikeyspecOTHERaaaaaaaaa');
        ($this->rename)('Mine now', $theirs);

        expect($theirs->fresh()->name)->toBeNull();
    });
});

describe('DELETE /account/api-keys/{id}', function () {
    beforeEach(function () {
        $this->key = apikeyspec_old_key($this->user, 'apikeyspecMINEaaaaaaaaaa');
        $this->delete = fn (?ApiKey $key = null, bool $withToken = true) => AccountRequests::send('DELETE', '/account/api-keys/' . ($key ?? $this->key)->id, [], $this->session, $withToken);
    });

    it('deletes the key', function () {
        ($this->delete)();

        expect($this->key->fresh()->isDeleted())->toBeTrue();
    });

    it('keeps the row', function () {
        ($this->delete)();

        expect(ApiKey::where('api_key', 'apikeyspecMINEaaaaaaaaaa')->exists())->toBeTrue();
    });

    it('says so', function () {
        ($this->delete)();

        expect(($this->page)())->toContain('deleted the key. It no longer works.');
    });

    it('needs the form\'s token', function () {
        ($this->delete)(withToken: false);

        expect($this->key->fresh()->isDeleted())->toBeFalse();
    });

    it('leaves someone else\'s alone', function () {
        $theirs = apikeyspec_old_key($this->other, 'apikeyspecOTHERaaaaaaaaa');
        ($this->delete)($theirs);

        expect($theirs->fresh()->isDeleted())->toBeFalse();
    });
});
