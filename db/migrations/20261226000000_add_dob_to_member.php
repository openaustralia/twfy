<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

/**
 * Adds each member's date of birth, as the parser's people.csv files give it. NULL when only part of the date is known.
 */
final class AddDobToMember extends AbstractMigration
{
    public function change(): void
    {
        $this->table('member')
            ->addColumn('dob', 'date', ['null' => true, 'after' => 'title'])
            ->update();
    }
}
