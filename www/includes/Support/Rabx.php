<?php

/**
 * @file
 * The RABX ("RPC using Anything But XML") writer from mySociety's commonlib, phplib/rabx.php, revision 1.26.
 *
 * Copyright (c) 2004 UK Citizens Online Democracy. All rights reserved.
 * Email: chris@mysociety.org; WWW: http://www.mysociety.org/
 *
 * This file is free software; you can redistribute it and/or modify it under the terms of the GNU Affero General
 * Public License as published by the Free Software Foundation, either version 3 of the License, or (at your option)
 * any later version. Source: https://github.com/mysociety/commonlib/blob/master/phplib/rabx.php
 */

namespace OpenAustralia\TWFY\Support;

use InvalidArgumentException;

/**
 * Writes PHP values in RABX's wire format, for the API's output=rabx.
 */
final class Rabx {

    /**
     * The wire representation of a value.
     */
    public static function encode(mixed $x): string {
        $buffer = '';
        self::write($x, $buffer);
        return $buffer;
    }

    /**
     * Appends the wire representation of a value to the buffer.
     */
    private static function write(mixed $x, string &$buffer): void {
        if (is_object($x)) {
            throw new InvalidArgumentException("can't pass objects over RABX");
        }
        if (is_array($x)) {
            $n = count($x);
            $isList = true;
            for ($i = 0; $i < $n; ++$i) {
                if (!array_key_exists($i, $x)) {
                    $isList = false;
                    break;
                }
            }
            if ($isList) {
                $buffer .= 'L';
                self::netstring($n, $buffer);
                for ($i = 0; $i < $n; ++$i) {
                    self::write($x[$i], $buffer);
                }
            }
            else {
                $buffer .= 'A';
                self::netstring($n, $buffer);
                foreach ($x as $k => $v) {
                    self::write($k, $buffer);
                    self::write($v, $buffer);
                }
            }
            return;
        }
        if (is_null($x)) {
            $buffer .= 'N';
            return;
        }
        if (is_bool($x)) {
            $buffer .= 'I1:' . ($x ? '1' : '0') . ',';
            return;
        }
        if (is_int($x)) {
            $buffer .= 'I';
        }
        elseif (is_float($x)) {
            $buffer .= 'R';
        }
        elseif (is_string($x)) {
            $buffer .= 'T';
        }
        self::netstring($x, $buffer);
    }

    /**
     * Appends a value to the buffer as a netstring.
     */
    private static function netstring(mixed $x, string &$buffer): void {
        $string = (string) $x;
        $buffer .= strlen($string) . ':' . $string . ',';
    }

}
