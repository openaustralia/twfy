<?php

/**
 * @file
 * Joining at /user/?pg=join, and where the other old /user/ addresses go. Uses fictional people.
 */

require_once __DIR__.'/../../../bootstrap.php';
require_once __DIR__.'/../../../../www/includes/utility.php';
require_once __DIR__.'/../../Support/AccountRequests.php';
require_once __DIR__.'/../../Support/MemberPageStubs.php';

use Illuminate\Events\Dispatcher;
use OpenAustralia\TWFY\Models\User;

uses(TransactionalTestCase::class);

defined('WEBPATH') || define('WEBPATH', '/');
defined('CONTACTEMAIL') || define('CONTACTEMAIL', 'contact@example.invalid');
defined('DOMAIN') || define('DOMAIN', 'example.org');

beforeEach(function () {
    MemberPageStubs::bind();
    $_SERVER['REMOTE_ADDR'] = '203.0.113.7';
    $this->mailWorks = true;
    $this->sent = [];
    set_mail_transport(function ($to, $subject, $message) {
        $this->sent[] = ['to' => $to, 'message' => $message];

        return $this->mailWorks;
    });
    $this->visitor = AccountRequests::visitor();
    $this->form = [
        'first_name' => 'Robin',
        'last_name' => 'Joinspec',
        'email' => 'robin.joinspec@example.org',
        'password' => 'correct-horse',
        'password_confirmation' => 'correct-horse',
        'news' => '0',
    ];
    $this->join = fn (array $changes = [], bool $withToken = true) => AccountRequests::send('POST', '/user/?pg=join', $changes + $this->form, $this->visitor, $withToken);
    $this->after = fn (): string => AccountRequests::send('GET', '/user/?pg=join', [], $this->visitor)->getContent();
    $this->joined = fn (): ?User => User::where('email', 'robin.joinspec@example.org')->first();
});

afterEach(function () {
    set_mail_transport(null);
    unset($_SERVER['REMOTE_ADDR']);
    MemberPageStubs::restoreVisitor();
    laravel_spec_new_request();
});

describe('GET /user/?pg=join', function () {
    it('shows the form', function () {
        expect(($this->after)())->toContain('Join OpenAustralia.org.au');
    });

    it('shows the form at the old file', function () {
        expect(AccountRequests::send('GET', '/user/index.php?pg=join')->getContent())->toContain('Join OpenAustralia.org.au');
    });

    describe('when signed in', function () {
        it('goes to their details', function () {
            $session = AccountRequests::signIn(User::create(['firstname' => 'Pat', 'lastname' => 'Joinspec', 'email' => 'pat.joinspec@example.org', 'confirmed' => true]));
            expect(AccountRequests::send('GET', '/user/?pg=join', [], $session)->headers->get('Location'))->toEndWith('/account');
        });
    });
});

describe('GET /user/', function () {
    beforeEach(function () {
        $this->visit = fn (string $query) => AccountRequests::send('GET', '/user/'.$query);
    });

    it('moves permanently', function () {
        expect(($this->visit)('?u=1')->getStatusCode())->toBe(301);
    });

    it('goes to the new page', function (string $query, string $path) {
        expect(($this->visit)($query)->headers->get('Location'))->toBe($path);
    })->with([
        'nothing asked for' => ['', '/account/'],
        'a public profile' => ['?u=1', '/account/'],
        'their own details' => ['?pg=edit', '/account/edit/'],
        'another user' => ['?pg=editother&u=42', '/admin/user.php?u=42'],
        'a list' => ['?pg[]=join', '/account/'],
    ]);
});

describe('POST /user/?pg=join', function () {
    describe('with good details', function () {
        beforeEach(fn () => $this->response = ($this->join)());

        it('saves the names', function () {
            expect(($this->joined)()->fullName())->toBe('Robin Joinspec');
        });

        it('hashes the password', function () {
            expect(password_verify('correct-horse', ($this->joined)()->password))->toBeTrue();
        });

        it('gives the User role', function () {
            expect(($this->joined)()->status)->toBe('User');
        });

        it('waits for confirmation', function () {
            expect(($this->joined)()->confirmed)->toBeFalse();
        });

        it('keeps the news choice', function () {
            expect(($this->joined)()->optin)->toBeFalse();
        });

        it('records the IP address', function () {
            expect(($this->joined)()->registrationip)->toBe('203.0.113.7');
        });

        it('records when, in UTC', function () {
            expect(($this->joined)()->getRawOriginal('registrationtime'))->toStartWith(gmdate('Y-m-d H'));
        });

        it('emails the address', function () {
            expect(array_column($this->sent, 'to'))->toBe(['robin.joinspec@example.org']);
        });

        it('emails the confirmation link', function () {
            $user = ($this->joined)();
            expect($this->sent[0]['message'])->toContain("/U/{$user->user_id}-{$user->registrationtoken}");
        });

        it('says to check email', function () {
            expect(($this->after)())->toContain('Check your email');
        });
    });

    it('ignores a role sent with the form', function () {
        ($this->join)(['status' => 'Superuser']);
        expect(($this->joined)()->status)->toBe('User');
    });

    it('needs only one name', function (array $names) {
        ($this->join)($names);
        expect(($this->joined)())->not->toBeNull();
    })->with([
        'first' => [['last_name' => '']],
        'last' => [['first_name' => '']],
    ]);

    describe('when the email fails', function () {
        it('says so', function () {
            $this->mailWorks = false;
            ($this->join)();
            expect(($this->after)())->toContain('send your email');
        });
    });

    describe('with a mistake', function () {
        it('adds nobody', function (array $changes) {
            ($this->join)($changes);
            expect(User::where('lastname', 'Joinspec')->exists())->toBeFalse();
        })->with([
            'a bad address' => [['email' => 'not-an-address']],
            'a short password' => [['password' => 'short', 'password_confirmation' => 'short']],
            'passwords that differ' => [['password_confirmation' => 'something-else']],
            'no news choice' => [['news' => '']],
        ]);

        it('goes back to the form', function () {
            expect(($this->join)(['email' => ''])->headers->get('Location'))->toEndWith('/user/?pg=join');
        });

        it('says what to fix', function () {
            ($this->join)(['email' => '']);
            expect(($this->after)())->toContain('Enter your email address');
        });

        it('keeps the name', function () {
            ($this->join)(['email' => '']);
            expect(($this->after)())->toContain('value="Robin"');
        });

        it('never repeats the password', function () {
            ($this->join)(['email' => '']);
            expect(($this->after)())->not->toContain('correct-horse');
        });
    });

    describe('with no name', function () {
        it('adds nobody', function () {
            ($this->join)(['first_name' => '', 'last_name' => '']);
            expect(($this->joined)())->toBeNull();
        });
    });

    describe('with an address already used', function () {
        it('says so', function () {
            User::create(['firstname' => 'Pat', 'lastname' => 'Other', 'email' => 'robin.joinspec@example.org']);
            ($this->join)();
            expect(($this->after)())->toContain('Someone has already joined with this email address');
        });
    });

    // Pressing Join twice sends two requests, and both can pass the check for an address already used.
    describe('with an address taken after the check', function () {
        beforeEach(function () {
            $events = User::getEventDispatcher();
            User::setEventDispatcher(new Dispatcher);
            User::creating(fn (User $user) => User::withoutEvents(fn () => User::create(['firstname' => 'Pat', 'email' => $user->email])) && true);
            try {
                $this->response = ($this->join)();
            } finally {
                $events ? User::setEventDispatcher($events) : User::unsetEventDispatcher();
            }
        });

        it('goes back to the form', function () {
            expect($this->response->headers->get('Location'))->toEndWith('/user/?pg=join');
        });

        it('says so', function () {
            expect(($this->after)())->toContain('Someone has already joined with this email address');
        });

        it('never repeats the password', function () {
            expect(($this->after)())->not->toContain('correct-horse');
        });
    });

    describe('without a CSRF token', function () {
        it('is refused', function () {
            expect(($this->join)([], false)->getStatusCode())->toBe(419);
        });
    });
});
