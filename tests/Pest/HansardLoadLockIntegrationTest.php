<?php

/**
 * @file
 * The lock that lets one Hansard or members load run at a time. Another load is played by a second connection.
 */

require_once __DIR__ . '/../bootstrap.php';
require_once __DIR__ . '/Support/OtherLoad.php';
require_once __DIR__ . '/Support/Xml2dbRunner.php';

use Illuminate\Support\Facades\Artisan;
use OpenAustralia\TWFY\XmlImport\HansardLoadLock;

uses(TransactionalTestCase::class);

describe('HansardLoadLock::acquire()', function () {
    afterEach(function () {
        HansardLoadLock::release();
    });

    it('takes a free lock', function () {
        expect(HansardLoadLock::acquire())->toBeTrue();
    });

    describe('when another load holds it', function () {
        beforeEach(function () {
            $this->other = new OtherLoad();
            $this->other->takeLock();
        });

        afterEach(function () {
            $this->other->end();
        });

        it('gives up at once', function () {
            expect(HansardLoadLock::acquire())->toBeFalse();
        });

        it('takes it once that load ends', function () {
            $this->other->end();
            expect(HansardLoadLock::acquire())->toBeTrue();
        });
    });
});

describe('HansardLoadLock::get()', function () {
    it('returns what the callback returns', function () {
        expect(HansardLoadLock::get(fn (): int => 3))->toBe(3);
    });

    it('gives the lock back afterwards', function () {
        HansardLoadLock::get(fn (): int => 3);
        expect((new OtherLoad())->takeLock())->toBeTrue();
    });

    it('gives the lock back when the callback throws', function () {
        try {
            HansardLoadLock::get(fn () => throw new RuntimeException('a made-up failure'));
        }
        catch (RuntimeException) {
        }
        expect((new OtherLoad())->takeLock())->toBeTrue();
    });

    describe('while another load holds it', function () {
        beforeEach(function () {
            $this->other = new OtherLoad();
            $this->other->takeLock();
        });

        afterEach(function () {
            $this->other->end();
        });

        it('returns false', function () {
            expect(HansardLoadLock::get(fn (): int => 3))->toBeFalse();
        });

        it('skips the callback', function () {
            $ran = false;
            HansardLoadLock::get(function () use (&$ran): void {
                $ran = true;
            });
            expect($ran)->toBeFalse();
        });
    });
});

describe('a load while another runs', function () {
    beforeEach(function () {
        $this->other = new OtherLoad();
        $this->other->takeLock();
    });

    afterEach(function () {
        $this->other->end();
    });

    it('stops hansard:load-state-members', function () {
        Artisan::call('hansard:load-state-members', ['state' => 'nsw', 'directory' => '/nonexistent']);
        expect(Artisan::output())->toContain('Another Hansard load is running');
    });

    it('stops importxml.php', function () {
        $runner = new Xml2dbRunner();
        $runner->implementation = 'php';
        $result = $runner->run(['--debates', '--date=2024-03-18', '--cronquiet']);
        $runner->cleanup();
        expect($result['status'])->toBe(75);
    });
});
