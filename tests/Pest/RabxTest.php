<?php

/**
 * @file
 * Rabx::encode() writes the same bytes as phplib's rabx_wire_wr(), which it replaces.
 */

require_once __DIR__ . '/../bootstrap.php';

use OpenAustralia\TWFY\Support\Rabx;

describe('Rabx::encode()', function () {
    it('writes a scalar', function (mixed $value, string $wire) {
        expect(Rabx::encode($value))->toBe($wire);
    })->with([
        'null' => [null, 'N'],
        'true' => [true, 'I1:1,'],
        'false' => [false, 'I1:0,'],
        'int' => [42, 'I2:42,'],
        'float' => [1.5, 'R3:1.5,'],
        'string' => ['Sam', 'T3:Sam,'],
        'multibyte string' => ['é', 'T2:é,'],
    ]);

    it('writes a list', function () {
        expect(Rabx::encode(['a', 1]))->toBe('L1:2,T1:a,I1:1,');
    });

    it('writes an associative array', function () {
        expect(Rabx::encode(['name' => 'Sam', 'id' => 7]))->toBe('A1:2,T4:name,T3:Sam,T2:id,I1:7,');
    });

    it('nests', function () {
        expect(Rabx::encode([['full_name' => 'Sam Senatorspec']]))->toBe('L1:1,A1:1,T9:full_name,T15:Sam Senatorspec,');
    });

    it('refuses an object', function () {
        Rabx::encode(new stdClass());
    })->throws(InvalidArgumentException::class);
});
