<?php

/**
 * @file
 * The site's error handler, called as Sentry's does: from strict-typed code, with the error number as an int.
 */

declare(strict_types=1);

require_once __DIR__.'/../bootstrap.php';
require_once __DIR__.'/../../www/includes/utility.php';

describe('error_handler()', function () {
    it('takes the error number as an int', function () {
        expect(@error_handler(E_WARNING, 'unserialize(): Error at offset 0', __FILE__, 1))->toBeFalse();
    });

    it('skips an error that @ suppressed', function () {
        ob_start();
        @error_handler(E_WARNING, 'unserialize(): Error at offset 0', __FILE__, 1);

        expect(ob_get_clean())->toBe('');
    });

    describe('on a live site', function () {
        beforeEach(function () {
            // In its own process, as DEVSITE is a constant and a fatal error exits.
            $includes = realpath(__DIR__.'/../../www/includes').'/';
            $this->output = function (string $level) use ($includes): string {
                // PHP ignores auto_prepend_file for -r code, so the code loads the coverage collector itself.
                $code = 'require "'.__DIR__.'/Support/subprocess-coverage.php"; define("DEVSITE", false); define("DOMAIN", "example.org"); define("INCLUDESPATH", "'.$includes.'");'
                    .'require "'.$includes.'../../vendor/autoload.php"; require "'.$includes.'utility.php";'
                    .'error_handler('.$level.', "A secret message", "A secret file", 1); echo "carried on";';

                return (string) shell_exec(escapeshellarg(PHP_BINARY).' -d error_log=/dev/null -r '.escapeshellarg($code));
            };
        });

        it('shows a visitor nothing of a warning', function () {
            expect(($this->output)('E_WARNING'))->toBe('carried on');
        });

        it('hides fatal error details', function () {
            expect(($this->output)('E_USER_ERROR'))->toBe("<p>Oops, sorry, an error has occurred!</p>\n");
        });
    });
});
