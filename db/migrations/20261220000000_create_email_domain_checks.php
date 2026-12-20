<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

/**
 * One row for each time we asked UserCheck about the domain part of an email address. Only the domain is stored, never
 * the part before the @.
 *
 * A row is kept for every attempt, so the number of rows in a window is what the budget counts, and a failed attempt
 * (outcome 'failed', verdict columns NULL) still counts because UserCheck may have charged for it. The newest
 * 'checked' row for a domain is its result, and its age decides when to ask again.
 */
final class CreateEmailDomainChecks extends AbstractMigration
{
    public function up(): void
    {
        $this->execute(<<<'SQL'
CREATE TABLE email_domain_checks (
  check_id int unsigned NOT NULL AUTO_INCREMENT,
  domain varchar(255) NOT NULL,
  outcome varchar(16) NOT NULL,
  disposable tinyint(1) DEFAULT NULL,
  relay_domain tinyint(1) DEFAULT NULL,
  mx tinyint(1) DEFAULT NULL,
  spam tinyint(1) DEFAULT NULL,
  blocklisted tinyint(1) DEFAULT NULL,
  checked_at datetime NOT NULL,
  PRIMARY KEY (check_id),
  KEY domain_checked_at (domain, checked_at),
  KEY checked_at (checked_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci
SQL);
    }

    public function down(): void
    {
        $this->table('email_domain_checks')->drop()->save();
    }
}
