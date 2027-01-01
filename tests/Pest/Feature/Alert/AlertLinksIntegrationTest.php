<?php

/**
 * @file
 * The links in alert emails, which confirm, stop, restart or unsubscribe. Uses fictional people and addresses.
 */

require_once __DIR__.'/../../../bootstrap.php';
require_once __DIR__.'/../../../../www/includes/utility.php';
require_once __DIR__.'/../../Support/AccountRequests.php';
require_once __DIR__.'/../../Support/AlertFixtures.php';
require_once __DIR__.'/../../Support/MemberFixtures.php';
require_once __DIR__.'/../../Support/MemberPageStubs.php';

use OpenAustralia\TWFY\EmailSuppressions;
use OpenAustralia\TWFY\Models\Alert;
use OpenAustralia\TWFY\Models\AlertDailyCount;

uses(TransactionalTestCase::class);

defined('WEBPATH') || define('WEBPATH', '/');
defined('CONTACTEMAIL') || define('CONTACTEMAIL', 'contact@example.invalid');
defined('DOMAIN') || define('DOMAIN', 'example.org');

beforeEach(function () {
    MemberPageStubs::bind();
    MemberFixtures::term(97401, ['first_name' => 'Robin', 'last_name' => 'Alertlinks']);
    $this->pending = AlertFixtures::alert('sam.alertlinks@example.org', 'speaker:97401', false, false, 'pendingtoken');
    $this->live = AlertFixtures::alert('sam.alertlinks@example.org', 'budget', true, false, 'livetoken');
    $this->other = AlertFixtures::alert('alex.alertlinks@example.org', 'budget', true, false, 'othertoken');
    $this->get = fn (string $uri) => AccountRequests::send('GET', $uri);
    $this->post = fn (string $uri, array $input = []) => AccountRequests::send('POST', $uri, $input);
});

afterEach(function () {
    MemberPageStubs::restoreVisitor();
    laravel_spec_new_request();
});

describe('GET /alert/confirm/', function () {
    it('asks first', function () {
        expect(($this->get)('/alert/confirm/?t='.$this->pending->token)->getContent())->toContain('Start this alert');
    });

    it('names the person', function () {
        expect(($this->get)('/alert/confirm/?t='.$this->pending->token)->getContent())->toContain('Robin Alertlinks contributes');
    });

    it('confirms nothing', function () {
        ($this->get)('/alert/confirm/?t='.$this->pending->token);
        expect($this->pending->fresh()->confirmed)->toBeFalse();
    });

    it('starts no session', function () {
        expect(($this->get)('/alert/confirm/?t='.$this->pending->token)->headers->getCookies())->toBe([]);
    });

    describe('at the short link', function () {
        it('asks first', function () {
            expect(($this->get)('/A/'.$this->pending->token)->getContent())->toContain('Start this alert');
        });
    });

    describe('with a bad token', function () {
        it('answers 400', function (string $token) {
            expect(($this->get)('/alert/confirm/?t='.urlencode(str_replace('{id}', (string) $this->pending->alert_id, $token)))->getStatusCode())->toBe(400);
        })->with([
            'a wrong secret' => '{id}-wrongtoken',
            'no id' => 'nonsense',
            'nothing' => '',
            'no secret' => '{id}-',
            'an unknown alert' => '999999999-pendingtoken',
        ]);
    });

    describe('with an array token', function () {
        it('answers 400', function () {
            expect(($this->get)('/alert/confirm/?t[]=x')->getStatusCode())->toBe(400);
        });
    });
});

describe('POST /alert/confirm/', function () {
    it('confirms the alert', function () {
        ($this->post)('/alert/confirm/', ['t' => $this->pending->token]);
        expect($this->pending->fresh()->confirmed)->toBeTrue();
    });

    it('says so', function () {
        expect(($this->post)('/alert/confirm/', ['t' => $this->pending->token])->getContent())->toContain('Your alert is confirmed');
    });

    describe('with the older :: separator', function () {
        it('confirms the alert', function () {
            ($this->post)('/alert/confirm/', ['t' => $this->pending->alert_id.'::pendingtoken']);
            expect($this->pending->fresh()->confirmed)->toBeTrue();
        });
    });

    describe('with a bad token', function () {
        it('answers 400', function () {
            expect(($this->post)('/alert/confirm/', ['t' => $this->pending->alert_id.'-wrongtoken'])->getStatusCode())->toBe(400);
        });

        it('confirms nothing', function () {
            ($this->post)('/alert/confirm/', ['t' => $this->pending->alert_id.'-wrongtoken']);
            expect($this->pending->fresh()->confirmed)->toBeFalse();
        });
    });

    // Tokens are reused in other links and survive email changes, so following one is not fresh proof that the
    // address receives mail. Suppressions are lifted by hand.
    describe('for a suppressed address', function () {
        beforeEach(function () {
            EmailSuppressions::suppress('sam.alertlinks@example.org', 'hard_bounce');
        });

        it('confirms the alert', function () {
            ($this->post)('/alert/confirm/', ['t' => $this->pending->token]);
            expect($this->pending->fresh()->confirmed)->toBeTrue();
        });

        it('leaves the suppression in place', function () {
            ($this->post)('/alert/confirm/', ['t' => $this->pending->token]);
            expect(EmailSuppressions::isSuppressed('sam.alertlinks@example.org'))->toBeTrue();
        });

        describe('when the alert was already confirmed', function () {
            it('still succeeds', function () {
                expect(($this->post)('/alert/confirm/', ['t' => $this->live->token])->getStatusCode())->toBe(200);
            });

            it('leaves the suppression in place', function () {
                ($this->post)('/alert/confirm/', ['t' => $this->live->token]);
                expect(EmailSuppressions::isSuppressed('sam.alertlinks@example.org'))->toBeTrue();
            });
        });
    });
});

describe('GET /alert/delete/', function () {
    it('asks first', function () {
        expect(($this->get)('/alert/delete/?t='.$this->live->token)->getContent())->toContain('Stop this alert');
    });

    it('escapes the keyword', function () {
        $alert = AlertFixtures::alert('sam.alertlinks@example.org', '<b>tax</b>', true, false, 'tagtoken');
        expect(($this->get)('/alert/delete/?t='.$alert->token)->getContent())->toContain('&lt;b&gt;tax&lt;/b&gt;');
    });

    it('deletes nothing', function () {
        ($this->get)('/D/'.$this->live->token);
        expect($this->live->fresh()->deleted)->toBeFalse();
    });
});

describe('POST /alert/delete/', function () {
    it('deletes the alert', function () {
        ($this->post)('/alert/delete/', ['t' => $this->live->token]);
        expect($this->live->fresh()->deleted)->toBeTrue();
    });

    it('offers to start it again', function () {
        expect(($this->post)('/alert/delete/', ['t' => $this->live->token])->getContent())->toContain('action="/alert/undelete/"');
    });

    it('leaves the address\'s other alerts', function () {
        ($this->post)('/alert/delete/', ['t' => $this->live->token]);
        expect($this->pending->fresh()->deleted)->toBeFalse();
    });
});

describe('POST /alert/undelete/', function () {
    it('starts the alert again', function () {
        $this->live->fill(['deleted' => true])->save();
        ($this->post)('/alert/undelete/', ['t' => $this->live->token]);
        expect($this->live->fresh()->deleted)->toBeFalse();
    });
});

describe('GET /alert/unsubscribe/', function () {
    it('asks first', function () {
        expect(($this->get)('/alert/unsubscribe/?t='.$this->live->token)->getContent())->toContain('Unsubscribe from all alerts');
    });

    it('removes nothing', function () {
        ($this->get)('/alert/unsubscribe/?t='.$this->live->token);
        expect($this->live->fresh()->deleted)->toBeFalse();
    });
});

describe('POST /alert/unsubscribe/', function () {
    describe('from the page', function () {
        beforeEach(function () {
            AlertDailyCount::query()->delete();
            ($this->post)('/alert/unsubscribe/', ['t' => $this->live->token]);
        });

        it('removes every alert at the address', function () {
            expect(Alert::query()->where('email', 'sam.alertlinks@example.org')->where('deleted', false)->count())->toBe(0);
        });

        it('leaves other addresses', function () {
            expect($this->other->fresh()->deleted)->toBeFalse();
        });

        it('counts the confirmed one as stopped', function () {
            expect(AlertDailyCount::sum('alerts_deleted'))->toEqual(1);
        });
    });

    // RFC 8058: the token is in the address and the body says List-Unsubscribe=One-Click.
    describe('from a mail app', function () {
        it('removes every alert at the address', function () {
            ($this->post)('/alert/unsubscribe/?t='.$this->live->token, ['List-Unsubscribe' => 'One-Click']);
            expect(Alert::query()->where('email', 'sam.alertlinks@example.org')->where('deleted', false)->count())->toBe(0);
        });
    });

    describe('when repeated', function () {
        it('still succeeds', function () {
            ($this->post)('/alert/unsubscribe/', ['t' => $this->live->token]);
            expect(($this->post)('/alert/unsubscribe/', ['t' => $this->live->token])->getStatusCode())->toBe(200);
        });
    });
});
