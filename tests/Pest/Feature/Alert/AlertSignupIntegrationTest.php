<?php

/**
 * @file
 * Asking for an email alert at /alert/, through Laravel's routes. Uses fictional people and addresses.
 */

require_once __DIR__.'/../../../bootstrap.php';
require_once __DIR__.'/../../../../www/includes/utility.php';
require_once __DIR__.'/../../Support/AccountRequests.php';
require_once __DIR__.'/../../Support/AlertFixtures.php';
require_once __DIR__.'/../../Support/MemberFixtures.php';
require_once __DIR__.'/../../Support/MemberPageStubs.php';

use OpenAustralia\TWFY\Alerts\Suggestions;
use OpenAustralia\TWFY\Models\Alert;
use OpenAustralia\TWFY\Models\User;

uses(TransactionalTestCase::class);

defined('WEBPATH') || define('WEBPATH', '/');
defined('CONTACTEMAIL') || define('CONTACTEMAIL', 'contact@example.invalid');
defined('DOMAIN') || define('DOMAIN', 'example.org');

beforeEach(function () {
    MemberPageStubs::bind();
    MemberFixtures::term(97301, ['first_name' => 'Robin', 'last_name' => 'Alertsignup']);
    $this->sent = [];
    set_mail_transport(function ($to) {
        $this->sent[] = $to;

        return true;
    });
    $this->visitor = AccountRequests::visitor();
    $this->post = fn (array $input, ?array $session = null, bool $withToken = true) => AccountRequests::send('POST', '/alert/', $input, $session ?? $this->visitor, $withToken);
    $this->after = fn (?array $session = null): string => AccountRequests::send('GET', '/alert/', [], $session ?? $this->visitor)->getContent();
});

afterEach(function () {
    set_mail_transport(null);
    MemberPageStubs::restoreVisitor();
    laravel_spec_new_request();
});

describe('GET /alert/', function () {
    it('shows the form', function () {
        expect(AccountRequests::send('GET', '/alert/', [], $this->visitor)->getContent())->toContain('Set up this alert');
    });

    it('lists the person', function () {
        expect(AccountRequests::send('GET', '/alert/', [], $this->visitor)->getContent())->toContain('value="97301"');
    });

    it('posts to the folder address', function () {
        expect(AccountRequests::send('GET', '/alert/', [], $this->visitor)->getContent())->toContain('action="/alert/"');
    });

    it('gives the autocomplete the person', function () {
        expect(AccountRequests::send('GET', '/alert/', [], $this->visitor)->getContent())->toContain('"name":"Robin Alertsignup"');
    });

    describe('with only=1 and a person', function () {
        it('asks to confirm', function () {
            expect(AccountRequests::send('GET', '/alert/?only=1&pid=97301', [], $this->visitor)->getContent())->toContain('<strong>Robin Alertsignup</strong> speaks.');
        });

        it('adds no alert', function () {
            AccountRequests::send('GET', '/alert/?only=1&pid=97301', [], $this->visitor);
            expect(Alert::query()->where('criteria', 'speaker:97301')->exists())->toBeFalse();
        });
    });

    describe('with only=1 and a keyword', function () {
        it('escapes the keyword', function () {
            expect(AccountRequests::send('GET', '/alert/?only=1&keyword=a%22b', [], $this->visitor)->getContent())->toContain('value="a&quot;b"');
        });
    });

    describe('at the old file', function () {
        it('shows the form', function () {
            expect(AccountRequests::send('GET', '/alert/index.php', [], $this->visitor)->getContent())->toContain('Set up this alert');
        });
    });
});

describe('POST /alert/', function () {
    describe('when signed out', function () {
        beforeEach(function () {
            ($this->post)(['email' => 'sam.alertsignup@example.org', 'pid' => '97301']);
            $this->alert = Alert::query()->where('email', 'sam.alertsignup@example.org')->first();
        });

        it('adds the alert', function () {
            expect($this->alert->criteria)->toBe('speaker:97301');
        });

        it('waits for confirmation', function () {
            expect($this->alert->confirmed)->toBeFalse();
        });

        it('emails the address', function () {
            expect($this->sent)->toBe(['sam.alertsignup@example.org']);
        });

        it('says to check email', function () {
            expect(($this->after)())->toContain('Check your email');
        });
    });

    it('redirects to the folder address', function () {
        expect(($this->post)(['email' => 'sam.alertsignup@example.org', 'pid' => '97301'])->headers->get('Location'))->toEndWith('/alert/');
    });

    describe('when signed in', function () {
        beforeEach(function () {
            $user = User::create(['firstname' => 'Pat', 'lastname' => 'Alertsignup', 'email' => 'pat.alertsignup@example.org', 'password' => 'stored-hash', 'confirmed' => true]);
            $this->session = AccountRequests::signIn($user);
            ($this->post)(['email' => 'someone.else@example.org', 'keyword' => 'budget'], $this->session);
            $this->alert = Alert::query()->where('criteria', 'budget')->first();
        });

        it('uses the account\'s address', function () {
            expect($this->alert->email)->toBe('pat.alertsignup@example.org');
        });

        it('starts it at once', function () {
            expect($this->alert->confirmed)->toBeTrue();
        });

        it('sends no email', function () {
            expect($this->sent)->toBe([]);
        });

        it('says it was added', function () {
            expect(($this->after)($this->session))->toContain('You\'ll get an email on any day when &#039;budget&#039; is mentioned');
        });
    });

    describe('with an alert already started', function () {
        it('says so', function () {
            AlertFixtures::alert('sam.alertsignup@example.org', 'speaker:97301');
            ($this->post)(['email' => 'sam.alertsignup@example.org', 'pid' => '97301']);
            expect(($this->after)())->toContain('You already have this alert');
        });
    });

    describe('without a person or keyword', function () {
        it('adds no alert', function () {
            ($this->post)(['email' => 'sam.alertsignup@example.org']);
            expect(Alert::query()->where('email', 'sam.alertsignup@example.org')->exists())->toBeFalse();
        });

        it('says what is missing', function () {
            ($this->post)(['email' => 'sam.alertsignup@example.org']);
            expect(($this->after)())->toContain('Please choose a person, enter a word or phrase, or both');
        });
    });

    describe('with a keyword of 0', function () {
        it('adds nothing', function (string $keyword) {
            ($this->post)(['email' => 'zero.alertspec@example.org', 'keyword' => $keyword]);
            expect(Alert::query()->where('email', 'zero.alertspec@example.org')->exists())->toBeFalse();
        })->with(['0', ' 0 ']);
    });

    describe('with an unknown person', function () {
        it('adds no alert', function () {
            ($this->post)(['email' => 'sam.alertsignup@example.org', 'pid' => '97399']);
            expect(Alert::query()->where('email', 'sam.alertsignup@example.org')->exists())->toBeFalse();
        });
    });

    describe('with a bad email address', function () {
        it('adds no alert', function () {
            ($this->post)(['email' => 'not-an-address', 'pid' => '97301']);
            expect(Alert::query()->where('criteria', 'speaker:97301')->exists())->toBeFalse();
        });
    });

    describe('without a CSRF token', function () {
        it('is refused', function () {
            expect(($this->post)(['email' => 'sam.alertsignup@example.org', 'pid' => '97301'], null, false)->getStatusCode())->toBe(419);
        });
    });
});

describe('Suggestions::for()', function () {
    beforeEach(function () {
        MemberFixtures::term(97302, ['first_name' => 'Kim', 'last_name' => 'Alertsignup']);
        foreach (['a', 'b'] as $who) {
            AlertFixtures::alert("$who.alertsignup@example.org", 'speaker:97301');
            AlertFixtures::alert("$who.alertsignup@example.org", 'speaker:97302');
        }
    });

    it('suggests who followers also follow', function () {
        expect(Suggestions::for('sam.alertsignup@example.org', 97301)->pluck('person_id')->all())->toBe([97302]);
    });

    it('leaves out who they already follow', function () {
        AlertFixtures::alert('sam.alertsignup@example.org', 'speaker:97302');
        expect(Suggestions::for('sam.alertsignup@example.org', 97301)->all())->toBe([]);
    });

    it('needs two followers', function () {
        Alert::query()->where('email', 'b.alertsignup@example.org')->where('criteria', 'speaker:97302')->delete();
        expect(Suggestions::for('sam.alertsignup@example.org', 97301)->all())->toBe([]);
    });
});
