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
use OpenAustralia\TWFY\Models\Member;
use OpenAustralia\TWFY\Models\User;

uses(TransactionalTestCase::class);

defined('WEBPATH') || define('WEBPATH', '/');
defined('CONTACTEMAIL') || define('CONTACTEMAIL', 'contact@example.invalid');
defined('DOMAIN') || define('DOMAIN', 'example.org');

beforeEach(function () {
    MemberPageStubs::bind();
    MemberFixtures::term(97301, ['first_name' => 'Robin', 'last_name' => 'Alertsignup']);
    $this->sent = [];
    $this->messages = [];
    set_mail_transport(function ($to, $subject, $message) {
        $this->sent[] = $to;
        $this->messages[] = $message;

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

    it('gives the autocomplete their party', function () {
        MemberFixtures::term(97302, ['first_name' => 'Kim', 'last_name' => 'Partyspec', 'party' => 'Example Party']);

        expect(AccountRequests::send('GET', '/alert/', [], $this->visitor)->getContent())->toContain('"party":"Example Party"');
    });

    it('starts on the kind of alert the link fills in', function (string $query, string $kind) {
        expect(AccountRequests::send('GET', '/alert/'.$query, [], $this->visitor)->getContent())->toMatch('/value="'.$kind.'" checked/');
    })->with([
        'nothing' => ['', 'person'],
        'a person' => ['?pid=97301', 'person'],
        'a word' => ['?keyword=budget', 'word'],
        'both' => ['?pid=97301&keyword=budget', 'both'],
    ]);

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
        describe('for someone signed in', function () {
            it('says so', function () {
                $user = User::create(['firstname' => 'Sam', 'lastname' => 'Alertsignup', 'email' => 'sam.alertsignup@example.org', 'password' => 'stored-hash', 'confirmed' => true]);
                $session = AccountRequests::signIn($user);
                AlertFixtures::alert('sam.alertsignup@example.org', 'speaker:97301');
                ($this->post)(['pid' => '97301'], $session);
                expect(($this->after)($session))->toContain('You already have this alert');
            });
        });

        describe('for a visitor', function () {
            beforeEach(function () {
                $this->alert = AlertFixtures::alert('sam.alertsignup@example.org', 'speaker:97301');
                ($this->post)(['email' => 'sam.alertsignup@example.org', 'pid' => '97301']);
            });

            it('shows what a new address sees', function () {
                $existing = ($this->after)();
                ($this->post)(['email' => 'new.alertsignup@example.org', 'pid' => '97301']);
                expect($existing)->toContain('Check your email')->toBe(($this->after)());
            });

            it('emails the address that it has the alert', function () {
                expect($this->messages)->toHaveCount(1)->{0}->toContain('that you already have');
            });

            it('adds no second alert', function () {
                expect(Alert::query()->where('email', 'sam.alertsignup@example.org')->count())->toBe(1);
            });
        });
    });

    describe('with an alert a visitor\'s address had stopped', function () {
        beforeEach(function () {
            $this->alert = AlertFixtures::alert('sam.alertsignup@example.org', 'speaker:97301', true, true);
            ($this->post)(['email' => 'sam.alertsignup@example.org', 'pid' => '97301']);
        });

        it('leaves it stopped', function () {
            expect($this->alert->fresh()->deleted)->toBeTrue();
        });

        it('emails the link that restarts it', function () {
            expect($this->messages)->toHaveCount(1)->{0}->toContain("/A/{$this->alert->token}");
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

    describe('with a kind that needs more', function () {
        beforeEach(function () {
            $this->send = fn (array $input) => ($this->post)($input + ['email' => 'kind.alertspec@example.org']);
        });

        it('adds nothing', function (array $input) {
            ($this->send)($input);
            expect(Alert::query()->where('email', 'kind.alertspec@example.org')->exists())->toBeFalse();
        })->with([
            'a person, with nobody chosen' => [['kind' => 'person']],
            'a word, left empty' => [['kind' => 'word']],
            'both, with no word' => [['kind' => 'both', 'pid' => '97301']],
            'both, with no person' => [['kind' => 'both', 'keyword' => 'budget']],
        ]);

        it('says what is missing', function () {
            ($this->send)(['kind' => 'both', 'pid' => '97301']);
            expect(($this->after)())->toContain('Please enter a word or phrase');
        });

        it('stays on that kind', function () {
            ($this->send)(['kind' => 'both', 'pid' => '97301']);
            expect(($this->after)())->toMatch('/value="both" checked/');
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

    it('leaves out who has left Parliament', function (array $end) {
        Member::query()->where('person_id', 97302)->update($end);
        expect(Suggestions::for('sam.alertsignup@example.org', 97301)->all())->toBe([]);
    })->with([
        'on a known date' => [['left_house' => '2025-05-03']],
        'on an unknown date' => [['left_reason' => 'unknown']],
    ]);

    it('leaves out who they already follow', function () {
        AlertFixtures::alert('sam.alertsignup@example.org', 'speaker:97302');
        expect(Suggestions::for('sam.alertsignup@example.org', 97301)->all())->toBe([]);
    });

    it('leaves out nobody when the address is unproven', function () {
        AlertFixtures::alert('sam.alertsignup@example.org', 'speaker:97302');
        expect(Suggestions::for(null, 97301)->pluck('person_id')->all())->toBe([97302]);
    });

    it('needs two followers', function () {
        Alert::query()->where('email', 'b.alertsignup@example.org')->where('criteria', 'speaker:97302')->delete();
        expect(Suggestions::for('sam.alertsignup@example.org', 97301)->all())->toBe([]);
    });
});
