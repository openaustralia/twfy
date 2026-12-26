<?php

declare(strict_types=1);

use Phinx\Seed\AbstractSeed;

/**
 * Seeds the `api_key` table from db/seeds/data/api_key.csv: a working and an expired key for Sample User, from UsersSeeder.
 */
final class ApiKeySeeder extends AbstractSeed
{
    use CsvSeederTrait;

    public function run(): void
    {
        $this->loadCsv($this, 'api_key', 'api_key.csv', ['disabled', 'expires_at', 'deleted_at']);
    }
}
