<?php

/**
 * @file
 * The parts of utility.php that need a process of their own: tests/bootstrap.php stubs twfy_debug() and
 * format_date(), the error handler reads constants, and major_summary() needs a stand-in URL and database.
 */

declare(strict_types=1);

/** Runs PHP with only utility.php loaded, and returns what it prints and logs. */
function utility_spec_run(string $code, int $expectedStatus = 0): string
{
    $script = tempnam(sys_get_temp_dir(), 'utility');
    file_put_contents($script, "<?php\nrequire ".var_export(dirname(__DIR__, 3).'/www/includes/utility.php', true).";\n".$code);
    $process = proc_open(
        [PHP_BINARY, '-d', 'auto_prepend_file='.__DIR__.'/subprocess-coverage.php', '-d', 'error_log=/dev/stdout', $script],
        [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
        $pipes
    );
    $output = stream_get_contents($pipes[1]);
    $errors = stream_get_contents($pipes[2]);
    $status = proc_close($process);
    unlink($script);
    if ($status !== $expectedStatus) {
        throw new RuntimeException($output.$errors);
    }

    return $output;
}

function utility_spec_debug(string $level, string $header): string
{
    return utility_spec_run(
        "define('DEBUGTAG', 'DEBUG');\n\$_GET['DEBUG'] = ".var_export($level, true).";\n".
        'twfy_debug('.var_export($header, true).", '<text>');"
    );
}

/** What a fatal error logs and shows. A live site needn't show a warning, or the details of any error. */
function utility_spec_error(string $setup = ''): string
{
    return utility_spec_run(<<<PHP
        define('DEVSITE', false);
        define('DOMAIN', 'example.org');
        $setup
        error_handler(E_USER_ERROR, 'Something broke', __FILE__, 8);
        PHP, 1);
}

/** major_summary() over invented rows: two debates and a Senate one, then written answers. */
function utility_spec_summary(string $call): string
{
    return utility_spec_run(<<<'PHP'
        class URL {
            private array $vars = [];
            public function __construct(private string $page) {}
            public function insert(array $vars): void { $this->vars = $vars; }
            public function generate(): string { return "/{$this->page}/".($this->vars['id'] ?? ''); }
        }
        function parlDBQuery(string $sql): object {
            if (str_contains($sql, 'major=4')) {
                $rows = [
                    ['section_id' => 0, 'body' => 'First portfolio', 'gid' => 'x/1.0'],
                    ['section_id' => 1, 'body' => 'First question', 'gid' => 'x/1.1'],
                    ['section_id' => 0, 'body' => 'Second portfolio', 'gid' => 'x/2.0'],
                ];
            } else {
                preg_match('/major IN \(([\d,]+)\)/', $sql, $m);
                $rows = array_values(array_filter([
                    ['major' => 101, 'body' => 'Senate topic', 'gid' => 'x/3.0'],
                    ['major' => 1, 'body' => 'House topic', 'gid' => 'x/4.0'],
                ], fn ($row) => in_array($row['major'], explode(',', $m[1]))));
            }
            if (str_contains($sql, 'limit 1')) {
                $rows = array_slice($rows, 0, 1);
            }
            return new class($rows) {
                public function __construct(private array $all) {}
                public function rows(): int { return count($this->all); }
                public function field(int $i, string $name): string|int { return $this->all[$i][$name]; }
            };
        }
        $hansardmajors = [
            1 => ['title' => 'House debates', 'page_all' => 'debates'],
            4 => ['title' => 'Written answers', 'page_all' => 'wrans'],
            101 => ['title' => 'Senate debates', 'page_all' => 'senate'],
        ];
        $today = gmmktime(0, 0, 0, date('m'), date('d'), date('Y'));
        $on = fn (int $days) => ['timestamp' => $today - $days * 86400, 'hdate' => '2001-02-03'];
        $oneDate = ['date' => '2001-02-03', 1 => [], 4 => [], 101 => []];
        PHP."\n".$call);
}

describe('twfy_debug()', function () {
    it('shows headers up to the level', function (string $level, string $header) {
        expect(utility_spec_debug($level, $header))->toContain("<strong>$header</strong></span> &lt;text&gt;");
    })->with([
        'level 1' => ['1', 'SKIN'],
        'level 2' => ['2', 'SQL'],
        'level 3' => ['3', 'SQLRESULT'],
        'level 4 shows all' => ['4', 'DATA'],
        'above the top level' => ['9', 'DATA'],
    ]);

    it('hides headers above the level', function (string $level, string $header) {
        expect(utility_spec_debug($level, $header))->toBe('');
    })->with([
        'level 1' => ['1', 'SQL'],
        'level 2' => ['2', 'SQLRESULT'],
        'no level' => ['', 'SKIN'],
    ]);
});

describe('format_date()', function () {
    it('formats a date', function () {
        expect(utility_spec_run("echo format_date('2001-02-03', 'j F Y');"))->toBe('3 February 2001');
    });

    it('is empty for something else', function () {
        expect(utility_spec_run("echo format_date('yesterday', 'j F Y');"))->toBe('');
    });
});

describe('relative_time()', function () {
    it('gives the date after a month', function () {
        expect(utility_spec_run("define('LONGDATEFORMAT', 'j F Y'); echo relative_time('2001-02-03 04:05:06');"))->toBe('3 February 2001');
    });
});

describe('get_cookie_var()', function () {
    it('reads a cookie', function (string $name, string $expected) {
        expect(utility_spec_run("\$_COOKIE = ['place' => 'Exampleton']; echo get_cookie_var('$name', 'default');"))->toBe($expected);
    })->with(['that is set' => ['place', 'Exampleton'], 'that is missing' => ['nope', 'default']]);
});

describe('adodb_backtrace()', function () {
    it('shows each kind of argument', function () {
        $output = utility_spec_run('function caller(...$args) { return adodb_backtrace(false); } echo caller(true, false, null, [1, 2], new stdClass, "<b>");');

        expect($output)->toContain('caller(true, false, null, Array[2], Object:stdClass, &lt;b&gt;)');
    });
});

describe('error_handler() on a dev site', function () {
    it('shows the error without a page', function () {
        expect(utility_spec_run("define('DEVSITE', true); error_handler(E_WARNING, 'Something broke', 'nowhere.php', 8);"))
            ->toContain("Message:\tSomething broke");
    });
});

describe('error_handler() on a live site', function () {
    it('ignores a deprecation', function () {
        expect(utility_spec_run("error_reporting(E_ALL); define('DEVSITE', false); error_handler(E_DEPRECATED, 'Old code', 'nowhere.php', 8);"))->toBe('');
    });

    it('describes the request', function (string $line) {
        $setup = "\$_SERVER['REQUEST_URI'] = '/page'; \$_SERVER['HTTP_REFERER'] = 'https://example.org/from';".
            "\$_SERVER['HTTP_USER_AGENT'] = 'SpecAgent';";

        expect(utility_spec_error($setup))->toContain($line);
    })->with([
        "URL:\t\thttps://example.org/page",
        "Referer:\thttps://example.org/from",
        "User-Agent:\tSpecAgent",
        "Message:\tSomething broke",
    ]);

    it('says when there is no request', function (string $line) {
        expect(utility_spec_error())->toContain($line);
    })->with(['running from command line', "Referer:\tNone", "User-Agent:\tNone"]);

    it('lists what was posted', function (string $line) {
        expect(utility_spec_error("\$_POST = ['q' => 'tax', 'ids' => [1, 2], 'bad' => [\"\\xff\"]];"))->toContain($line);
    })->with(['q => tax', 'ids => [1,2]', "bad => Array\n"]);

    it('apologises without a page', function () {
        expect(utility_spec_error())->toContain('<p>Oops, sorry, an error has occurred!</p>');
    });

    it('hands the apology to the page', function () {
        $setup = '$PAGE = new class { public function error_message(array $m, bool $fatal): void { echo "PAGE: ".$m["title"]; } };';

        expect(utility_spec_error($setup))->toContain('PAGE: Sorry, an error has occurred');
    });
});

describe('major_summary()', function () {
    it('names how recent each day is', function (int $days, string $label) {
        $output = utility_spec_summary("major_summary([1 => \$on($days)]);");

        expect($output)->toContain($label);
    })->with([
        'yesterday' => [1, "Yesterday's <a"],
        'older' => [30, 'The most recent  <a'],
    ]);

    it('names a day this week', function () {
        $output = utility_spec_summary('echo gmdate("l", $on(3)["timestamp"]), "|"; major_summary([1 => $on(3)]);');
        [$day, $html] = explode('|', $output);

        expect($html)->toContain("$day's <a");
    });

    it('lists every chamber for one date', function (string $text) {
        expect(utility_spec_summary('major_summary($oneDate);'))->toContain($text);
    })->with([
        '<ul id="hansard-day" class="hansard-day">',
        '<a href="/senate/3.0">Senate topic</a>',
        '<a href="/debates/4.0">House topic</a>',
        '<li>First portfolio<ul><li><a href="/wrans/1.1">First question</a></ul><li>Second portfolio<ul></ul></ul></ul>',
    ]);

    it('uses a given list address', function () {
        $output = utility_spec_summary('major_summary([1 => $on(1) + ["listurl" => "/given"]]);');

        expect($output)->toContain('<a href="/given">House debates</a>:');
    });

    it('draws a card under a heading', function (string $text) {
        expect(utility_spec_summary('major_summary($oneDate, "", null, "Latest");'))->toContain($text);
    })->with(['>Latest</h5><ul class="hansard-day !m-0', '</a></strong> <ul class="!list-none">', 'First portfolio<ul class="!list-none">']);

    it('leaves out filtered chambers', function () {
        expect(utility_spec_summary('major_summary($oneDate, "", [1]);'))
            ->not->toContain('Senate topic')
            ->not->toContain('Written answers');
    });

    it('limits the rows', function () {
        expect(utility_spec_summary('major_summary($oneDate, 1);'))->not->toContain('House topic');
    });

    it('dates written answers by their own day', function () {
        expect(utility_spec_summary('major_summary([4 => $on(1)]);'))->toContain('First question');
    });
});
