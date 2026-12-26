<?php

/**
 * @file
 * A search result in an alert email. Uses made-up debates.
 */

require_once __DIR__.'/../../bootstrap.php';
require_once __DIR__.'/../../../www/includes/utility.php';
require_once __DIR__.'/../../../www/includes/easyparliament/member.php';

use OpenAustralia\TWFY\Alerts\EmailItem;

defined('DOMAIN') || define('DOMAIN', 'www.example.org');
defined('SHORTDATEFORMAT') || define('SHORTDATEFORMAT', 'j M Y');

describe('EmailItem', function () {
    beforeEach(function () {
        $this->row = [
            'parent' => ['body' => 'Children&#8217;s Example Bill 2036'],
            'hdate' => '2036-03-04',
            'listurl' => '/debates/?id=2036-03-04.3.2',
            'body' => 'Let&#8217;s spend &#163;5 on the <span class="hi">budget</span> &#8212; now &amp; later',
            'speaker' => ['house' => 1, 'title' => '', 'first_name' => 'Ren&eacute;e', 'last_name' => 'Exampleton', 'constituency' => 'Testville'],
        ];
    });

    it('writes stored entities as characters and marks the words found', function () {
        expect(EmailItem::text($this->row))->toBe(
            "Children’s Example Bill 2036 (4 Mar 2036)\nhttps://".DOMAIN."/debates/?id=2036-03-04.3.2\n".
            "Renée Exampleton: Let’s spend £5 on the *budget* — now & later\n\n"
        );
    });

    it('manages without a speaker', function () {
        expect(EmailItem::text(['speaker' => []] + $this->row))->toContain("\nLet’s spend");
    });
});
