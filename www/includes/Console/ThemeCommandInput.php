<?php

namespace OpenAustralia\TWFY\Console;

use Illuminate\Support\Carbon;

/**
 * Reads the --house and month options the debate phrase and theme commands share.
 *
 * @mixin \Illuminate\Console\Command
 */
trait ThemeCommandInput {

    /**
     * The houses picked with --house, or every one, or null after saying no house has a name given.
     *
     * @return list<\OpenAustralia\TWFY\Debates\DebatesHouse>|null
     *   The houses.
     */
    private function chosenHouses(): ?array {
        $houses = Houses::chosen($this->option('house'));
        if ($houses === []) {
            $this->components->error('No house is called ' . implode(' or ', $this->option('house')) . '.');
            return null;
        }
        return $houses;
    }

    /**
     * The first day of a month given as YYYY-MM, the default when none is given, or false when it can't be read.
     */
    private function monthOption(?string $option, ?Carbon $default = null): Carbon|false|null {
        if ($option === null) {
            return $default;
        }
        if (preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $option) !== 1) {
            return false;
        }
        return Carbon::createFromFormat('Y-m-d', $option . '-01')->startOfDay();
    }

}
