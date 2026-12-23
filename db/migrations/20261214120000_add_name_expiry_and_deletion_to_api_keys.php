<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class AddNameExpiryAndDeletionToApiKeys extends AbstractMigration
{
    public function up(): void
    {
        // The dates are UTC, written by the database clock, like created and disabled.
        $this->table('api_key')
            ->addColumn('name', 'string', ['limit' => 100, 'null' => true, 'after' => 'api_key'])
            ->addColumn('expires_at', 'datetime', ['null' => true, 'after' => 'disabled'])
            ->addColumn('deleted_at', 'datetime', ['null' => true, 'after' => 'expires_at'])
            ->addIndex(['user_id'], ['name' => 'user_id'])
            ->update();

        // Lets the account page count a key's calls by period from the index alone.
        $this->table('api_stats')
            ->addIndex(['api_key', 'query_time'], ['name' => 'api_key_query_time'])
            ->removeIndexByName('api_key')
            ->update();
    }

    public function down(): void
    {
        $this->table('api_stats')
            ->addIndex(['api_key'], ['name' => 'api_key'])
            ->removeIndexByName('api_key_query_time')
            ->update();

        $this->table('api_key')
            ->removeIndexByName('user_id')
            ->removeColumn('deleted_at')
            ->removeColumn('expires_at')
            ->removeColumn('name')
            ->update();
    }
}
