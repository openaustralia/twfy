<?php

declare(strict_types=1);

use Phinx\Seed\AbstractSeed;

/**
 * Seeds the `alerts` table from db/seeds/data/alerts.csv: some of each kind for Sample User,
 * from UsersSeeder, and one address for each kind of alert email that Percy shows, none of them with an account.
 */
final class AlertsSeeder extends AbstractSeed
{
    use CsvSeederTrait;

    public function run(): void
    {
        $this->loadCsv($this, 'alerts', 'alerts.csv');
    }
}
