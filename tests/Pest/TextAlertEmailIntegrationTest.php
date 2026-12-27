<?php

require_once __DIR__.'/../bootstrap.php';
require_once __DIR__.'/../../www/includes/utility.php';

use OpenAustralia\TWFY\Alerts\AlertResults;
use OpenAustralia\TWFY\Alerts\TextAlertEmail;

if (! defined('SHORTDATEFORMAT')) {
    define('SHORTDATEFORMAT', 'j M Y');
}

uses(TransactionalTestCase::class);

/**
 * The text email for one alert that found this many speeches.
 */
function text_alert_email(int $speeches, bool $registered = false, array $overrides = []): string
{
    $row = $overrides + [
        'gid' => '2026-10-14.3.1',
        'major' => 1,
        'hdate' => '2026-10-14',
        'hpos' => 1,
        'parent' => ['body' => 'Bills &#8212; Example Bill'],
        'body' => 'The <span class="hi">budget</span> is here',
        'listurl' => '/debates/?id=2026-10-14.3.1',
        'speaker' => ['house' => 1, 'title' => '', 'first_name' => 'Alex', 'last_name' => 'Example', 'constituency' => 'Exampleton'],
    ];
    $results = AlertResults::fromSearch(7, 'tokenexample', 'budget', ['searchdescription' => 'containing the word budget', 'rows' => array_fill(0, $speeches, $row)], '2026-10-15');

    return TextAlertEmail::write([$results], $registered);
}

describe('TextAlertEmail::write()', function () {
    it('writes an alert with one speech', function () {
        expect(text_alert_email(1))->toBe(<<<'TEXT'
            The word budget : 1 House of Representatives debate
            ===================================================

            Bills - Example Bill (14 Oct 2026)
            http://www.openaustralia.org/debates/?id=2026-10-14.3.1
            Alex Example: The *budget* is here

            To unsubscribe from your alert for items containing the word budget, please use:
            http://www.openaustralia.org/D/7-tokenexample

            ====================

            If you register on the site, you will be able to manage your
            alerts there as well as post comments. :)

            TEXT);
    });

    it('links to the rest when there are more than three', function () {
        expect(text_alert_email(4))->toContain("The word budget : 4 House of Representatives debates\n", "See more:\nhttp://www.openaustralia.org/search/?s=budget+section:debate&o=d\n");
    });

    it('has no link to more when there are three', function () {
        expect(text_alert_email(3))->not->toContain('See more');
    });

    it('starts with the words when nobody is named as speaking', function () {
        expect(text_alert_email(1, overrides: ['speaker' => []]))->toContain("\nThe *budget* is here\n");
    });

    it('links to the account of someone who has one', function () {
        expect(text_alert_email(1, registered: true))->toContain('As a registered user, visit http://www.openaustralia.org/user/');
    });
});
