<?php

/**
 * Another Hansard load, played by a second connection to the test database.
 *
 * A second connection is needed because MySQL lets the connection that holds a named lock take it again.
 */
final class OtherLoad {

    private ?PDO $connection;

    /**
     * Connects to the test database.
     */
    public function __construct() {
        $dsn = sprintf('mysql:host=%s;port=%s;dbname=%s', getenv('DB_HOST') ?: '127.0.0.1', getenv('DB_PORT') ?: '3306', getenv('DB_NAME'));
        $this->connection = new PDO($dsn, (string) getenv('DB_USER'), (string) getenv('DB_PASSWORD'));
    }

    /**
     * Takes the Hansard load lock, or returns false at once when someone else holds it.
     */
    public function takeLock(): bool {
        return (int) $this->connection->query("SELECT GET_LOCK(CONCAT('hansard-load:', DATABASE()), 0)")->fetchColumn() === 1;
    }

    /**
     * Ends the load, which gives back the lock.
     */
    public function end(): void {
        $this->connection = null;
    }

}
