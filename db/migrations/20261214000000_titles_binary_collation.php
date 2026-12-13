<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

/**
 * Compares Wikipedia titles byte for byte, as wikipedia.php matches them, since utf8mb4_0900_ai_ci counts titles that
 * differ only in case or accents as one and so can't hold them all under the primary key.
 */
final class TitlesBinaryCollation extends AbstractMigration
{
    public function up(): void
    {
        // The table is large, so a database already converted by scripts/convert-to-utf8mb4.php is left alone.
        if ($this->collation() === 'utf8mb4_bin') {
            return;
        }
        $this->execute("ALTER TABLE titles MODIFY title varchar(190) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL DEFAULT ''");
    }

    public function down(): void
    {
        $this->execute("ALTER TABLE titles MODIFY title varchar(190) CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci NOT NULL DEFAULT ''");
    }

    private function collation(): ?string
    {
        $row = $this->fetchRow("SELECT COLLATION_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'titles' AND COLUMN_NAME = 'title'");
        return $row['COLLATION_NAME'] ?? null;
    }
}
