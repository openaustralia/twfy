<?php

/**
 * @file
 * The lock that lets one Hansard or members load run at a time. Another load is played by a second connection.
 */

require_once __DIR__ . '/../bootstrap.php';
require_once __DIR__ . '/Support/Xml2dbRunner.php';

use Illuminate\Support\Facades\Artisan;
use OpenAustralia\TWFY\XmlImport\HansardLoadLock;

uses(TransactionalTestCase::class);

/**
 * A second connection to the test database, standing in for another load.
 */
function load_lock_spec_other_load(): PDO {
    $dsn = sprintf('mysql:host=%s;port=%s;dbname=%s', getenv('DB_HOST') ?: '127.0.0.1', getenv('DB_PORT') ?: '3306', getenv('DB_NAME'));
    return new PDO($dsn, (string) getenv('DB_USER'), (string) getenv('DB_PASSWORD'));
}

describe('HansardLoadLock::acquire()', function () {
    afterEach(function () {
        HansardLoadLock::release();
    });

    it('takes a free lock', function () {
        expect(HansardLoadLock::acquire())->toBeTrue();
    });

    describe('when another load holds it', function () {
        beforeEach(function () {
            $this->other = load_lock_spec_other_load();
            $this->other->query("SELECT GET_LOCK(CONCAT('hansard-load:', DATABASE()), 0)");
        });

        it('gives up at once', function () {
            expect(HansardLoadLock::acquire())->toBeFalse();
        });

        it('takes it once that load ends', function () {
            $this->other = null;
            expect(HansardLoadLock::acquire())->toBeTrue();
        });
    });
});

describe('a load while another runs', function () {
    beforeEach(function () {
        $this->other = load_lock_spec_other_load();
        $this->other->query("SELECT GET_LOCK(CONCAT('hansard-load:', DATABASE()), 0)");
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
