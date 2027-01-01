<?php

require_once __DIR__.'/../../../bootstrap.php';
require_once __DIR__.'/../../../../www/includes/utility.php';

use OpenAustralia\TWFY\Alerts\AlertResults;
use OpenAustralia\TWFY\Alerts\TextAlertEmail;

defined('DOMAIN') || define('DOMAIN', 'www.example.org');
defined('SHORTDATEFORMAT') || define('SHORTDATEFORMAT', 'j M Y');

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
        expect(text_alert_email(1))->toBe(str_replace('www.example.org', DOMAIN, <<<'TEXT'
            The word budget : 1 House of Representatives debate
            ===================================================

            Bills — Example Bill (14 Oct 2026)
            https://www.example.org/debates/?id=2026-10-14.3.1
            Alex Example: The *budget* is here

            To unsubscribe from your alert for items containing the word budget, please use:
            https://www.example.org/D/7-tokenexample

            ====================

            If you register on the site, you will be able to manage your
            alerts there as well as post comments. :)

            TEXT));
    });

    it('links to the rest of over three', function () {
        expect(text_alert_email(4))->toContain("The word budget : 4 House of Representatives debates\n", "See more:\nhttps://".DOMAIN."/search/?s=budget+section:debate&o=d\n");
    });

    it('has no link to more for three', function () {
        expect(text_alert_email(3))->not->toContain('See more');
    });

    it('starts with the words when no name', function () {
        expect(text_alert_email(1, overrides: ['speaker' => []]))->toContain("\nThe *budget* is here\n");
    });

    it('links people to their account', function () {
        expect(text_alert_email(1, registered: true))->toContain('As a registered user, visit https://'.DOMAIN.'/user/');
    });
});
