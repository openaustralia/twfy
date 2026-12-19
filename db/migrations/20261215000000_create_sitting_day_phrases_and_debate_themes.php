<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

/**
 * The key phrases of each house's sitting days, found with TextRank, and the themes of each house's month.
 *
 * Phrases are compared byte for byte, so "maori" and "māori" are two phrases rather than a clash on the unique key.
 */
final class CreateSittingDayPhrasesAndDebateThemes extends AbstractMigration
{
    public function up(): void
    {
        $this->execute(<<<'SQL'
CREATE TABLE sitting_day_phrases (
  id bigint unsigned NOT NULL AUTO_INCREMENT,
  major int NOT NULL,
  hdate date NOT NULL,
  phrase varchar(191) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
  label varchar(191) NOT NULL,
  score double NOT NULL,
  occurrences int unsigned NOT NULL,
  created_at timestamp NULL DEFAULT NULL,
  updated_at timestamp NULL DEFAULT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY sitting_day_phrases_day_phrase (major, hdate, phrase),
  KEY sitting_day_phrases_phrase (major, phrase, hdate)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci
SQL);
        $this->execute(<<<'SQL'
CREATE TABLE debate_themes (
  id bigint unsigned NOT NULL AUTO_INCREMENT,
  major int NOT NULL,
  month date NOT NULL,
  `rank` tinyint unsigned NOT NULL,
  phrase varchar(191) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
  label varchar(191) NOT NULL,
  score double NOT NULL,
  sitting_days int unsigned NOT NULL,
  created_at timestamp NULL DEFAULT NULL,
  updated_at timestamp NULL DEFAULT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY debate_themes_month_rank (major, month, `rank`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci
SQL);
    }

    public function down(): void
    {
        $this->execute('DROP TABLE debate_themes');
        $this->execute('DROP TABLE sitting_day_phrases');
    }
}
