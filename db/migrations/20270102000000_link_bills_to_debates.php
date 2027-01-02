<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

/**
 * Lets bills hold the bills Hansard names, and links each to the debate headings that name it.
 *
 * A bill is known by its parliament's own ID for it, such as r7553, which it keeps in both houses. The parliament is
 * part of the key so that state bills can't clash with federal ones.
 */
final class LinkBillsToDebates extends AbstractMigration
{
    public function up(): void
    {
        $this->table('bills')
            ->addColumn('parliament', 'string', ['limit' => 10, 'null' => false, 'default' => 'federal', 'after' => 'id'])
            ->addColumn('source_id', 'string', ['limit' => 50, 'null' => true, 'after' => 'parliament', 'comment' => "The parliament's own ID for the bill, such as r7553, in lower case"])
            ->addIndex(['parliament', 'source_id'], ['unique' => true, 'name' => 'parliament_source_id'])
            ->update();

        $this->execute(<<<'SQL'
CREATE TABLE bill_debates (
  bill_id int NOT NULL,
  epobject_id int NOT NULL COMMENT 'The debate heading, as in hansard.epobject_id',
  PRIMARY KEY (bill_id, epobject_id),
  KEY epobject_id (epobject_id),
  CONSTRAINT bill_debates_bill_id FOREIGN KEY (bill_id) REFERENCES bills (id) ON DELETE CASCADE,
  CONSTRAINT bill_debates_epobject_id FOREIGN KEY (epobject_id) REFERENCES hansard (epobject_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci
SQL);
    }

    public function down(): void
    {
        $this->table('bill_debates')->drop()->save();
        $this->table('bills')
            ->removeIndexByName('parliament_source_id')
            ->removeColumn('source_id')
            ->removeColumn('parliament')
            ->update();
    }
}
