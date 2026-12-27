<?php

/**
 * @file
 * The command staff use to stop an address's alerts. Uses fictional addresses.
 */

require_once __DIR__.'/../../../bootstrap.php';
require_once __DIR__.'/../../Support/AlertFixtures.php';

use OpenAustralia\TWFY\Console\DeleteAlertsCommand;
use OpenAustralia\TWFY\Models\Alert;
use OpenAustralia\TWFY\Models\AlertDailyCount;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;

uses(TransactionalTestCase::class);

describe('alerts:delete', function () {
    beforeEach(function () {
        AlertFixtures::alert('alice@example.invalid', 'budget');
        AlertFixtures::alert('alice@example.invalid', 'tax', false);
        AlertFixtures::alert('bob@example.invalid', 'budget');
        AlertDailyCount::query()->delete();

        $input = new ArrayInput([]);
        $input->setStream(fopen('data://text/plain,'.rawurlencode("alice@example.invalid\n\nnobody@example.invalid\n"), 'r'));
        $this->output = new BufferedOutput;
        $command = new DeleteAlertsCommand;
        $command->setLaravel(twfy_laravel());
        $command->run($input, $this->output);
        $this->left = fn (string $email): int => Alert::where('email', $email)->where('deleted', false)->count();
    });

    it('stops all of an address\'s alerts', function () {
        expect(($this->left)('alice@example.invalid'))->toBe(0);
    });

    it('leaves other addresses alone', function () {
        expect(($this->left)('bob@example.invalid'))->toBe(1);
    });

    it('counts the confirmed ones', function () {
        expect(AlertDailyCount::sum('alerts_deleted'))->toEqual(1);
    });

    it('counts the lost subscriber', function () {
        expect(AlertDailyCount::sum('subscribers_lost'))->toEqual(1);
    });

    it('prints how many it stopped', function () {
        expect($this->output->fetch())->toMatch('/alice@example\.invalid.* 2 stopped/');
    });
});
