<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

/**
 * One row per Sydney day, counting alert emails sent and alerts and subscribers gained and lost. It holds no email
 * addresses. Nothing records when past alerts were deleted, so the counts start empty.
 */
final class CreateAlertDailyCounts extends AbstractMigration
{
    public function up(): void
    {
        $this->execute(
            'CREATE TABLE alert_daily_counts (
                date date NOT NULL,
                emails_sent int unsigned NOT NULL DEFAULT 0,
                alerts_added int unsigned NOT NULL DEFAULT 0,
                alerts_deleted int unsigned NOT NULL DEFAULT 0,
                subscribers_added int unsigned NOT NULL DEFAULT 0,
                subscribers_lost int unsigned NOT NULL DEFAULT 0,
                created_at timestamp NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (date)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci'
        );
    }

    public function down(): void
    {
        $this->table('alert_daily_counts')->drop()->save();
    }
}
