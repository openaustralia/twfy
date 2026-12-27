<?php

/**
 * @file
 * The daily counts of alerts and subscribers. Uses fictional addresses.
 */

require_once __DIR__.'/../../../bootstrap.php';
require_once __DIR__.'/../../Support/AlertFixtures.php';

use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use OpenAustralia\TWFY\Models\Alert as AlertModel;
use OpenAustralia\TWFY\Models\AlertDailyCount;

uses(TransactionalTestCase::class);

/**
 * The counts for a day, leaving out the zeros.
 *
 * @return array<string, int>
 */
function alert_counts_on(string $day = '2026-03-10'): array
{
    $row = AlertDailyCount::betweenDays($day, $day)->first(['emails_sent', 'alerts_added', 'alerts_deleted', 'subscribers_added', 'subscribers_lost']);

    return array_filter($row?->getAttributes() ?? []);
}

beforeEach(function () {
    // 11.30pm UTC on 9 March 2026 is 10.30am on 10 March in Sydney.
    Carbon::setTestNow('2026-03-09 23:30:00 UTC');
});

afterEach(function () {
    Carbon::setTestNow();
});

describe('AlertDailyCount::alertStarted()', function () {
    it('counts on the day in Sydney', function () {
        AlertFixtures::alert('alice@example.invalid', 'budget');

        expect(alert_counts_on())->toBe(['alerts_added' => 1, 'subscribers_added' => 1]);
    });

    it('counts a subscriber once for two alerts', function () {
        AlertFixtures::alert('alice@example.invalid', 'budget');
        AlertFixtures::alert('alice@example.invalid', 'tax');

        expect(alert_counts_on())->toBe(['alerts_added' => 2, 'subscribers_added' => 1]);
    });

    it('skips an unconfirmed alert', function () {
        AlertFixtures::alert('alice@example.invalid', 'budget', false);

        expect(alert_counts_on())->toBe([]);
    });

    it('counts an alert when it is confirmed', function () {
        $alert = AlertFixtures::alert('alice@example.invalid', 'budget', false);
        (new ALERT)->confirm($alert->alert_id.'-tokenexample');

        expect(alert_counts_on())->toBe(['alerts_added' => 1, 'subscribers_added' => 1]);
    });

    it('counts a link followed twice once', function () {
        $alert = AlertFixtures::alert('alice@example.invalid', 'budget', false);
        (new ALERT)->confirm($alert->alert_id.'-tokenexample');
        (new ALERT)->confirm($alert->alert_id.'-tokenexample');

        expect(alert_counts_on())->toBe(['alerts_added' => 1, 'subscribers_added' => 1]);
    });

    it('counts an alert that is restarted', function () {
        AlertFixtures::member(10001);
        AlertFixtures::alert('alice@example.invalid', 'speaker:10001', true, true);
        (new ALERT)->add(AlertFixtures::details(), false);

        expect(alert_counts_on())->toBe(['alerts_added' => 1, 'subscribers_added' => 1]);
    });
});

it('adds up the emails sent in a day', function () {
    AlertDailyCount::emailSent();
    AlertDailyCount::emailSent();

    expect(alert_counts_on())->toBe(['emails_sent' => 2]);
});

describe('AlertDailyCount::alertStopped()', function () {
    beforeEach(function () {
        $this->first = AlertFixtures::alert('alice@example.invalid', 'budget');
        $this->second = AlertFixtures::alert('alice@example.invalid', 'tax');
        Carbon::setTestNow('2026-03-11 01:00:00 UTC');
    });

    it('keeps a subscriber with another alert', function () {
        (new ALERT)->delete($this->first->alert_id.'-tokenexample');

        expect(alert_counts_on('2026-03-11'))->toBe(['alerts_deleted' => 1]);
    });

    it('counts one unsubscriber for all alerts', function () {
        (new ALERT)->delete_all_at_address($this->first->alert_id.'-tokenexample');

        expect(alert_counts_on('2026-03-11'))->toBe(['alerts_deleted' => 2, 'subscribers_lost' => 1]);
    });

    it('skips an alert never confirmed', function () {
        $alert = AlertFixtures::alert('bob@example.invalid', 'budget', false);
        (new ALERT)->delete($alert->alert_id.'-tokenexample');

        expect(alert_counts_on('2026-03-11'))->toBe([]);
    });

    it('skips a change of criteria', function () {
        $this->first->update(['criteria' => 'health']);

        expect(alert_counts_on('2026-03-11'))->toBe([]);
    });
});

describe('when the subscriber lookup fails', function () {
    beforeEach(function () {
        $this->alert = AlertFixtures::alert('alice@example.invalid', 'budget', false);
        $this->failing = true;
        $connection = AlertModel::query()->getConnection();
        $connection->beforeExecuting(function (string $query) use ($connection) {
            if ($this->failing && str_contains($query, 'exists')) {
                throw new QueryException($connection->getName() ?? '', $query, [], new RuntimeException('Lost connection'));
            }
        });
    });

    afterEach(function () {
        $this->failing = false;
    });

    it('still confirms the alert', function () {
        $this->alert->update(['confirmed' => true]);

        expect(AlertModel::find($this->alert->alert_id)->confirmed)->toBeTrue();
    });

    it('still stops the alert', function () {
        $this->alert->update(['confirmed' => true]);
        $this->alert->update(['deleted' => true]);

        expect(AlertModel::find($this->alert->alert_id)->deleted)->toBeTrue();
    });
});
