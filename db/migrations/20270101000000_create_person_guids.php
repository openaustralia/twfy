<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

/**
 * One row for each permanent person id (guid) the parser has given out, and the person_id it stands for.
 *
 * When two people turn out to be the same person, one id replaces the other. The replaced one keeps its row, with the
 * person it now stands for and the id that replaced it, so it can still be looked up.
 */
final class CreatePersonGuids extends AbstractMigration
{
    public function up(): void
    {
        $this->execute(<<<'SQL'
CREATE TABLE person_guids (
  guid varchar(64) NOT NULL,
  person_id int NOT NULL,
  replaced_by varchar(64) DEFAULT NULL,
  PRIMARY KEY (guid),
  KEY person_id (person_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci
SQL);
    }

    public function down(): void
    {
        $this->table('person_guids')->drop()->save();
    }
}
