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
        $result = HansardLoadLock::get(fn (): int => $this->load());
        if ($result === false) {
            $this->components->error(HansardLoadLock::BUSY);
            return self::FAILURE;
        }
        return $result;
    }

}
