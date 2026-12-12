<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

/**
 * Where Laravel Pennant keeps feature flag values, one row for each feature and person (the same table Pennant's own
 * migration makes).
 */
final class CreateFeaturesTable extends AbstractMigration
{
    public function up(): void
    {
        $this->execute(<<<'SQL'
CREATE TABLE features (
  id bigint unsigned NOT NULL AUTO_INCREMENT,
  name varchar(255) NOT NULL,
  scope varchar(255) NOT NULL,
  value text NOT NULL,
  created_at timestamp NULL DEFAULT NULL,
  updated_at timestamp NULL DEFAULT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY features_name_scope_unique (name, scope)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci
SQL);
    }

    public function down(): void
    {
        $this->execute('DROP TABLE features');
    }
}
