<?php

/**
 * @file
 * Name: convert-to-utf8mb4.php
 * Description: One-off conversion of a database made before Phinx to the character set, collation and row format
 * db/schema.sql gives every table: utf8mb4, utf8mb4_0900_ai_ci and Dynamic, with titles.title in utf8mb4_bin.
 *
 * Usage: php convert-to-utf8mb4.php [--run]
 *
 * Without --run it lists what it would change. It converts the smallest tables first and stops at the first that
 * fails, which is left as it was, so running it again carries on from there. Each table is copied as it converts, so
 * the database needs free space for the largest, and nothing can write to a table while it converts.
 * Converting from latin1 or utf8mb3 widens TEXT to MEDIUMTEXT and MEDIUMTEXT to LONGTEXT, so no text is cut short.
 */

if (array_diff(array_slice($argv, 1), ['--run']) !== []) {
    fwrite(STDERR, "Usage: php convert-to-utf8mb4.php [--run]\n");
    exit(2);
}
$run = in_array('--run', $argv, true);
require_once __DIR__ . '/../conf/general';

const TARGET = 'utf8mb4_0900_ai_ci';

/**
 * Prints a line with the time, so a long conversion shows it is still going.
 */
function say(string $line): void {
    echo date('H:i:s') . ' ' . $line . "\n";
}

$host = DB_HOST;
$port = 3306;
if (str_contains($host, ':')) {
    [$host, $port] = explode(':', $host, 2);
}
$db = new PDO("mysql:host=$host;port=$port;dbname=" . DB_NAME . ';charset=utf8mb4', DB_USER, DB_PASSWORD, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);

say('Database ' . DB_NAME . ($run ? ', converting' : ', listing only (add --run to convert)'));

$steps = [];
$default = $db->query('SELECT DEFAULT_COLLATION_NAME FROM information_schema.SCHEMATA WHERE SCHEMA_NAME = DATABASE()')->fetchColumn();
if ($default !== TARGET) {
    $steps[] = ["database default (was $default)", 'ALTER DATABASE `' . DB_NAME . '` CHARACTER SET utf8mb4 COLLATE ' . TARGET];
}

// Wikipedia titles that differ only in case or accents are different articles, so they keep a binary collation.
$titles = $db->query("SELECT t.TABLE_COLLATION, t.ROW_FORMAT, c.COLLATION_NAME, ROUND((t.DATA_LENGTH + t.INDEX_LENGTH) / 1024 / 1024) AS mb FROM information_schema.TABLES t JOIN information_schema.COLUMNS c ON c.TABLE_SCHEMA = t.TABLE_SCHEMA AND c.TABLE_NAME = t.TABLE_NAME AND c.COLUMN_NAME = 'title' WHERE t.TABLE_SCHEMA = DATABASE() AND t.TABLE_NAME = 'titles'")->fetch(PDO::FETCH_ASSOC);
if ($titles && ($titles['TABLE_COLLATION'] !== TARGET || $titles['COLLATION_NAME'] !== 'utf8mb4_bin' || $titles['ROW_FORMAT'] !== 'Dynamic')) {
    $dynamic = $titles['ROW_FORMAT'] === 'Dynamic' ? '' : ', ROW_FORMAT=DYNAMIC';
    $steps[] = ["titles ({$titles['TABLE_COLLATION']}, {$titles['ROW_FORMAT']}, {$titles['mb']} MB)", "ALTER TABLE `titles` MODIFY title varchar(190) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL DEFAULT '', DEFAULT CHARACTER SET utf8mb4 COLLATE " . TARGET . $dynamic];
}

$query = $db->prepare("SELECT TABLE_NAME, TABLE_COLLATION, ROW_FORMAT, ROUND((DATA_LENGTH + INDEX_LENGTH) / 1024 / 1024) AS mb FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE = 'BASE TABLE' AND (TABLE_COLLATION <> ? OR ROW_FORMAT <> 'Dynamic') AND TABLE_NAME NOT IN ('phinxlog', 'titles') ORDER BY DATA_LENGTH + INDEX_LENGTH");
$query->execute([TARGET]);
$tables = $query->fetchAll(PDO::FETCH_ASSOC);
foreach ($tables as $table) {
    // Compact rows limit an index key to 767 bytes, too few for some utf8mb4 keys.
    $dynamic = $table['ROW_FORMAT'] === 'Dynamic' ? '' : ', ROW_FORMAT=DYNAMIC';
    $steps[] = ["{$table['TABLE_NAME']} ({$table['TABLE_COLLATION']}, {$table['ROW_FORMAT']}, {$table['mb']} MB)", "ALTER TABLE `{$table['TABLE_NAME']}` CONVERT TO CHARACTER SET utf8mb4 COLLATE " . TARGET . $dynamic];
}

if ($steps === []) {
    say('Nothing to convert');
    exit(0);
}

$done = 0;
foreach ($steps as [$what, $sql]) {
    if (!$run) {
        say("Would convert $what: $sql");
        continue;
    }
    say("Converting $what");
    $started = microtime(true);
    try {
        $db->exec($sql);
    }
    catch (PDOException $e) {
        say("Stopped: $what failed, and is unchanged: " . $e->getMessage());
        say("$done of " . count($steps) . ' done. Run again to carry on from here once the cause is fixed.');
        exit(1);
    }
    $done++;
    say(sprintf('Converted %s in %.1fs', $what, microtime(true) - $started));
}
say($run ? "Done: $done converted" : count($steps) . ' to convert');
