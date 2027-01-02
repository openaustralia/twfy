<?php

/**
 * @file
 * artisan starting Sentry, so what the console commands report is sent. The DSN is made up and nothing is sent to it.
 */
describe('artisan', function () {
    describe('with a Sentry DSN', function () {
        it('starts Sentry', function () {
            $prepend = tempnam(sys_get_temp_dir(), 'sentry-spec');
            file_put_contents($prepend, <<<'PHP'
                <?php
                define('SENTRY_DSN', 'https://key@sentry.example.org/1');
                register_shutdown_function(function () {
                    echo 'DSN: '.\Sentry\SentrySdk::getCurrentHub()->getClient()?->getOptions()->getDsn()?->getHost();
                });
                PHP);
            // conf/general defines SENTRY_DSN again, which only warns, so the warning is hidden.
            $command = [PHP_BINARY, '-d', 'display_errors=0', '-d', "auto_prepend_file=$prepend", 'artisan', '--version'];
            $process = proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, dirname(__DIR__, 2));
            $output = stream_get_contents($pipes[1]);
            stream_get_contents($pipes[2]);
            proc_close($process);
            unlink($prepend);

            expect($output)->toContain('DSN: sentry.example.org');
        });
    });
});
