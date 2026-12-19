<?php

namespace OpenAustralia\TWFY\Console;

use OpenAustralia\TWFY\XmlImport\HansardLoadLock;

/**
 * Runs a load command's load() only while no other Hansard or members load is running, and gives up if one is.
 */
trait HoldsHansardLoadLock {

    /**
     * Takes the load lock, runs the load, and gives the lock back.
     */
    public function handle(): int {
        if (!HansardLoadLock::acquire()) {
            $this->components->error('Another Hansard load is running against this database. Try again when it has finished.');
            return self::FAILURE;
        }
        try {
            return $this->load();
        }
        finally {
            HansardLoadLock::release();
        }
    }

}
