<?php

/**
 * @file
 * Running scripts/send-usage-stats.php as the nightly cron job does. Uses
 * documentation IP addresses and made-up requests.
 */

require_once __DIR__.'/../bootstrap.php';
require_once __DIR__.'/../PageRenderingIntegrationTestCase.php';

use OpenAustralia\TWFY\Models\DataDownload;

uses(PageRenderingIntegrationTestCase::class);

// The script commits on its own connection, so a rolled back transaction can't clean up after it.
beforeEach(function () {
    if (! str_contains(getTestDbConfig()['name'], 'test')) {
        $this->markTestSkipped("Only runs against a database whose name contains 'test'");
    }
    DataDownload::query()->delete();
    $this->log = tempnam(sys_get_temp_dir(), 'data_access');
});

afterEach(function () {
    DataDownload::query()->delete();
    unlink($this->log);
});

describe('send-usage-stats.php --import', function () {
    describe('with more lines than 32 MB can track', function () {
        beforeEach(function () {
            $handle = gzopen($this->log, 'wb1');
            for ($i = 0; $i < 250000; $i++) {
                gzwrite($handle, "203.0.113.5 - - [21/Nov/2026:00:00:05 +1100] \"GET /scrapedxml/$i.xml HTTP/1.1\" 200 512 \"-\" \"ExampleBot/1.0\"\n");
            }
            gzclose($handle);

            $config = getTestDbConfig();
            $env = ['DB_HOST' => $config['host'], 'DB_USER' => $config['user'], 'DB_PASSWORD' => $config['pass'], 'DB_NAME' => $config['name']];
            $script = __DIR__.'/../../scripts/send-usage-stats.php';
            $process = proc_open(
                ['php', '-d', 'display_errors=stderr', $script, "--import={$this->log}"],
                [1 => ['pipe', 'w'], 2 => ['redirect', 1]],
                $pipes,
                dirname($script),
                $env + getenv(),
            );
            $this->output = stream_get_contents($pipes[1]);
            fclose($pipes[1]);
            $this->exit = proc_close($process);
        });

        it('imports every line', function () {
            expect($this->output)->toContain('Downloads imported: 250000')
                ->and($this->exit)->toBe(0);
        });
    });
});
