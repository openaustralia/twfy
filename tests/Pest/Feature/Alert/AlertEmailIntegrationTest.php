<?php

require_once __DIR__.'/../../../bootstrap.php';
require_once __DIR__.'/../../../../www/includes/utility.php';
require_once __DIR__.'/../../../../www/includes/laravel.php';
require_once __DIR__.'/../../../../www/includes/easyparliament/member.php';

use Illuminate\Support\Carbon;
use OpenAustralia\TWFY\Alerts\AlertEmail;
use OpenAustralia\TWFY\Alerts\AlertResults;
use OpenAustralia\TWFY\Models\Epobject;

defined('DOMAIN') || define('DOMAIN', 'example.org');
defined('IMAGEPATH') || define('IMAGEPATH', '/images/');

uses(TransactionalTestCase::class);

/**
 * A speech by a fictional Representative, under the heading "Bills: Example Bill".
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function alert_email_row(array $overrides = []): array
{
    return $overrides + [
        'gid' => '2026-10-14.3.1',
        'major' => 1,
        'hdate' => '2026-10-14',
        'hpos' => 1,
        'section_id' => 900001,
        'subsection_id' => 900002,
        'parent' => ['body' => 'Bills: Example Bill'],
        'body' => 'Our $3 billion plan for <span class="hi">climate</span> &amp; caf&eacute;s&#8230;',
        'listurl' => '/debates/?id=2026-10-14.2.1&s=climate#g3.1',
        'speaker' => ['house' => 1, 'title' => '', 'first_name' => 'Ren&eacute;e', 'last_name' => 'Example', 'constituency' => 'Exampleton', 'person_id' => 90001],
    ];
}

/**
 * A speech by a fictional Senator.
 *
 * @return array<string, mixed>
 */
function alert_email_senate_row(string $state = 'SA'): array
{
    return alert_email_row(['major' => 101, 'speaker' => ['house' => 2, 'title' => '', 'first_name' => 'Sam', 'last_name' => 'Sample', 'constituency' => $state, 'person_id' => 90002]]);
}

/**
 * What an alert found.
 *
 * @param  list<array<string, mixed>>|null  $rows  One speech by a Representative, if null.
 */
function alert_email_results(string $criteria, ?array $rows = null, int $id = 7): AlertResults
{
    return AlertResults::fromSearch($id, 'tokenexample', $criteria, ['searchdescription' => "containing the search '$criteria'", 'rows' => $rows ?? [alert_email_row()]], '2026-10-15');
}

function alert_email(array $alerts, bool $registered = true): AlertEmail
{
    return new AlertEmail($alerts, $registered, 'https://example.org/alert/unsubscribe/?t=7-tokenexample', Carbon::parse('2026-10-15'));
}

beforeEach(function () {
    Epobject::insert([['epobject_id' => 900001, 'body' => 'Bills'], ['epobject_id' => 900002, 'body' => 'Example Bill']]);
});

describe('AlertEmail::subject()', function () {
    it('names what the alerts follow', function (array $criteria, string $expected) {
        $alerts = array_map(alert_email_results(...), $criteria);

        expect(alert_email($alerts)->subject())->toBe("New in Parliament: $expected");
    })->with([
        'a person' => [['speaker:90001'], 'Renée Example'],
        'a word' => [['climate'], '“climate”'],
        'a phrase' => [['"cost of living"'], '“cost of living”'],
        'two words' => [['cheaper housing'], '“cheaper” and “housing”'],
        'a person and a word' => [['climate speaker:90001'], 'Renée Example mentioning “climate”'],
        'a search too complex to quote' => [['climate -coal'], "the search 'climate -coal'"],
        'two alerts' => [['speaker:90001', 'climate'], 'Renée Example and “climate”'],
        'five alerts' => [['speaker:90001', 'climate', 'water', 'roads', 'rail'], 'Renée Example, “climate” and 3 more of your alerts'],
    ]);
});

describe('AlertEmail::text()', function () {
    it('shows a speech and where it was said', function () {
        $site = DOMAIN;

        expect(alert_email([alert_email_results('speaker:90001')])->text())->toContain(<<<TEXT
            RENÉE EXAMPLE
            Member for Exampleton
            Spoke once since your last alert
            ------------------------------------------------------------

            Bills: Example Bill
            14 October 2026, House of Representatives
            Renée Example: Our \$3 billion plan for *climate* & cafés…
            Read it in Hansard:
            https://{$site}/debates/?id=2026-10-14.2.1&s=climate#g3.1

            Stop alerts about Renée Example:
            https://{$site}/D/7-tokenexample
            TEXT);
    });

    it('counts each house for a word', function () {
        $rows = [...array_fill(0, 4, alert_email_row()), alert_email_senate_row()];

        expect(alert_email([alert_email_results('climate', $rows)])->text())
            ->toContain('Mentioned 5 times since your last alert: 4 in the House, once in the Senate');
    });

    it('links to more for a house with more', function () {
        $rows = [...array_fill(0, 4, alert_email_row()), alert_email_senate_row()];
        preg_match_all('/^See more .*:$/m', alert_email([alert_email_results('climate', $rows)])->text(), $links);

        expect($links[0])->toBe(['See more in the House of Representatives:']);
    });

    it('links to more of what a person said', function () {
        expect(alert_email([alert_email_results('speaker:90001', array_fill(0, 4, alert_email_row()))])->text())->toContain('See more speeches:');
    });

    it('names a Senator\'s state in full', function (string $state, string $expected) {
        expect(alert_email([alert_email_results('speaker:90002', [alert_email_senate_row($state)])])->text())->toContain("Senator for $expected\n");
    })->with([['SA', 'South Australia'], ['ACT', 'the Australian Capital Territory'], ['Victoria', 'Victoria']]);

    it('invites people with no account to join', function () {
        expect(alert_email([alert_email_results('climate')], false)->text())->toContain('Join OpenAustralia.org.au', 'https://'.DOMAIN.'/user/?pg=join');
    });

    it('sends someone with an account to it', function () {
        expect(alert_email([alert_email_results('climate')])->text())->toContain("Manage your alerts:\nhttps://".DOMAIN.'/account/');
    });
});

describe('AlertEmail::html()', function () {
    it('marks the word it found', function () {
        expect(alert_email([alert_email_results('climate')])->html())->toMatch('~\$3 billion plan for <strong[^>]*>climate</strong> &amp; cafés…~');
    });

    it('escapes tags in a speech', function () {
        $html = alert_email([alert_email_results('climate', [alert_email_row(['body' => '&lt;script&gt;alert(1)&lt;/script&gt;'])])])->html();

        expect($html)->toContain('&lt;script&gt;alert(1)&lt;/script&gt;');
    });

    it('leaves out a name it does not have', function () {
        expect(alert_email([alert_email_results('climate', [alert_email_row(['speaker' => []])])])->html())->not->toContain('Example</strong>');
    });

    it('falls back to the parent\'s title', function () {
        $row = alert_email_row(['section_id' => 0, 'subsection_id' => 0, 'parent' => ['body' => 'Business of the House']]);

        expect(alert_email([alert_email_results('climate', [$row])])->html())->toContain('>Business of the House</a>');
    });

    describe('with 12 alerts', function () {
        beforeEach(function () {
            $this->html = alert_email(array_map(fn (int $id): AlertResults => alert_email_results("word$id", id: $id), range(1, 12)))->html();
        });

        it('shows ten in full', function () {
            expect(substr_count($this->html, ' id="alert-'))->toBe(10);
        });

        it('links to the others and to stop them', function () {
            expect($this->html)->toContain('https://'.DOMAIN.'/search/?s=word12&amp;o=d', 'https://'.DOMAIN.'/D/12-tokenexample');
        });
    });

    describe('with ten alerts full of long speeches', function () {
        beforeEach(function () {
            $body = str_repeat('Our plan for <span class="hi">climate</span> and housing. ', 12);
            $rows = [...array_fill(0, 3, alert_email_row(['body' => $body])), ...array_fill(0, 3, ['body' => $body] + alert_email_senate_row())];
            $this->html = alert_email(array_map(fn (int $id): AlertResults => alert_email_results("word$id", $rows, $id), range(1, 10)))->html();
        });

        it('stays small enough for Gmail', function () {
            expect(strlen($this->html))->toBeLessThanOrEqual(90000);
        });

        it('still names every alert', function () {
            expect($this->html)->toContain(...array_map(fn (int $id): string => "“word{$id}”</a>", range(1, 10)));
        });

        it('shows as many in full as fit', function () {
            expect(substr_count($this->html, ' id="alert-'))->toBeGreaterThan(4);
        });
    });
});
