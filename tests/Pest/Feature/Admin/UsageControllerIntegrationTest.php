<?php

/**
 * @file
 * The admin usage page, from the database to the HTML. Uses fictional people, keys, documentation IP addresses and
 * made-up requests.
 */

require_once __DIR__.'/../../../bootstrap.php';
require_once __DIR__.'/../../Support/AdminControllerTestCase.php';

use Illuminate\Support\Carbon;
use OpenAustralia\TWFY\Admin\UsageController;
use OpenAustralia\TWFY\Models\AlertDailyCount;
use OpenAustralia\TWFY\Models\ApiDailyUsage;
use OpenAustralia\TWFY\Models\ApiKey;
use OpenAustralia\TWFY\Models\DataDownload;
use OpenAustralia\TWFY\Models\User;

uses(AdminControllerTestCase::class);

/**
 * Creates a fictional person with a key, who made some calls today.
 */
function usage_page_key(string $name, string $url): void
{
    $user = User::create(['firstname' => $name, 'lastname' => '<Example>', 'email' => strtolower($name).'@example.test', 'url' => $url]);
    $key = ApiKey::create(['user_id' => $user->user_id, 'api_key' => 'usagepage'.strtolower($name).'aaaaaaaaaa', 'commercial' => 0, 'created' => '2026-01-01 00:00:00', 'reason' => "A school\n project"]);
    ApiDailyUsage::insert([['api_key_id' => $key->id, 'date' => gmdate('Y-m-d'), 'count' => 1234]]);
}

describe('UsageController::apiKeys()', function () {
    beforeEach(function () {
        usage_page_key('Ada', 'https://example.test/');
        usage_page_key('Bob', 'javascript:alert(1)');
        $this->html = $this->render(fn () => (new UsageController)->apiKeys());
    });

    it('draws the page around the table', function () {
        expect($this->html)->toStartWith('[page_start]');
    });

    it('lists a key holder', function () {
        expect($this->html)->toContain('Ada &lt;Example&gt;');
    });

    it('links a web address', function () {
        expect($this->html)->toContain('href="https://example.test/"');
    });

    it('does not link another kind of address', function () {
        expect($this->html)->not->toContain('javascript:');
    });

    it('links the other periods to its own page', function () {
        expect($this->html)->toContain('href="/admin/api_keys.php?period=7"');
    });

    it('sets the page key for the menu', function () {
        expect($GLOBALS['this_page'])->toBe('admin_api_keys');
    });
});

describe('UsageController::downloads()', function () {
    beforeEach(function () {
        DataDownload::create([
            'request_time' => gmdate('Y-m-d').' 00:00:01',
            'ip_address' => '203.0.113.5',
            'method' => 'GET',
            'path' => '/usage-page-spec.xml',
            'status' => 200,
            'bytes' => 512,
            'referrer' => '',
            'user_agent' => 'ExampleBot/1.0',
            'line_hash' => sha1(random_bytes(16)),
        ]);
        $this->html = $this->render(fn () => (new UsageController)->downloads());
    });

    it('lists a download', function () {
        expect($this->html)->toContain('/usage-page-spec.xml');
    });

    it('lists the visitor', function () {
        expect($this->html)->toContain('203.0.113.5');
    });

    it('links the other periods to its own page', function () {
        expect($this->html)->toContain('href="/admin/downloads.php?period=7"');
    });

    it('sets the page key for the menu', function () {
        expect($GLOBALS['this_page'])->toBe('admin_downloads');
    });
});

describe('UsageController::alertsPerDay()', function () {
    beforeEach(function () {
        // 11.30pm UTC on 9 March 2026 is 10.30am on 10 March in Sydney.
        Carbon::setTestNow('2026-03-09 23:30:00 UTC');
        AlertDailyCount::query()->delete();
    });

    afterEach(function () {
        Carbon::setTestNow();
    });

    /**
     * The table's rows, as the text of their cells.
     */
    function alerts_per_day_rows(string $html): array
    {
        preg_match_all('#<tr.*?</tr>#s', substr($html, strpos($html, '<tbody>')), $rows);

        return array_map(fn (string $row): string => trim(preg_replace('/\s+/', ' ', strip_tags($row))), $rows[0]);
    }

    it('says when nothing has been counted', function () {
        expect($this->render(fn () => (new UsageController)->alertsPerDay()))->toContain('Nothing counted for this period.');
    });

    it('lists each day, then the total', function () {
        AlertDailyCount::insert([
            ['date' => '2026-03-08', 'emails_sent' => 1200, 'alerts_added' => 3, 'alerts_deleted' => 1, 'subscribers_added' => 2, 'subscribers_lost' => 1],
            ['date' => '2026-03-10', 'emails_sent' => 34, 'alerts_added' => 0, 'alerts_deleted' => 0, 'subscribers_added' => 0, 'subscribers_lost' => 0],
        ]);

        expect(alerts_per_day_rows($this->render(fn () => (new UsageController)->alertsPerDay())))->toBe([
            '2026-03-10 34 0 0 0 0',
            '2026-03-09 0 0 0 0 0',
            '2026-03-08 1,200 3 1 2 1',
            'Total 1,234 3 1 2 1',
        ]);
    });

    it('starts at the first day of the period', function () {
        AlertDailyCount::insert([['date' => '2026-01-01', 'emails_sent' => 5]]);
        $_GET['period'] = '7';

        expect(alerts_per_day_rows($this->render(fn () => (new UsageController)->alertsPerDay())))->toHaveCount(8);
    });

    it('sets the page key for the menu', function () {
        $this->render(fn () => (new UsageController)->alertsPerDay());

        expect($GLOBALS['this_page'])->toBe('admin_alerts_per_day');
    });
});
