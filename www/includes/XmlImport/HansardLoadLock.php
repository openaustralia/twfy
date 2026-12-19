<?php

namespace OpenAustralia\TWFY\XmlImport;

use OpenAustralia\TWFY\Models\Hansard;

/**
 * A MySQL named lock that lets one Hansard or members load run at a time against a database.
 *
 * MySQL frees the lock when the connection that holds it ends, so a load that crashes or is killed leaves nothing
 * behind. The name includes the database's, as named locks are shared by every database on the server.
 */
final class HansardLoadLock {

    /**
     * Takes the lock, or returns false at once when another load holds it.
     */
    public static function acquire(): bool {
        $row = Hansard::query()->getConnection()->selectOne("SELECT GET_LOCK(CONCAT('hansard-load:', DATABASE()), 0) AS got");
        return (int) $row->got === 1;
    }

    /**
     * Gives the lock back.
     */
    public static function release(): void {
        Hansard::query()->getConnection()->selectOne("SELECT RELEASE_LOCK(CONCAT('hansard-load:', DATABASE())) AS released");
    }

}
