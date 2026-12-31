<?php

/**
 * @file
 * The text, date and form helpers in utility.php that can run in the test process.
 */

declare(strict_types=1);

require_once __DIR__.'/../../bootstrap.php';
require_once __DIR__.'/../../../www/includes/utility.php';
require_once __DIR__.'/../../../www/includes/lib_filter.php';

/** A time that long ago, in the form relative_time() takes. */
function utility_spec_ago(int $seconds): string
{
    return gmdate('Y-m-d H:i:s', time() - $seconds).' UTC';
}

describe('format_time()', function () {
    it('formats a time', function () {
        expect(format_time('14:05:00', 'g:i a'))->toBe('2:05 pm');
    });

    it('is empty for something else', function () {
        expect(format_time('2pm', 'H:i'))->toBe('');
    });
});

describe('relative_time()', function () {
    it('counts in the largest units', function (int $seconds, string $expected) {
        expect(relative_time(utility_spec_ago($seconds)))->toBe($expected);
    })->with([
        'one week' => [604800 + 60, '1 week ago'],
        'weeks and a day' => [2 * 604800 + 86400 + 60, '2 weeks, 1 day ago'],
        'weeks and days' => [604800 + 3 * 86400 + 60, '1 week, 3 days ago'],
        'one minute' => [90, '1 minute ago'],
        'minutes' => [5 * 60 + 30, '5 minutes ago'],
    ]);

    it('counts seconds under a minute', function () {
        expect(relative_time(utility_spec_ago(30)))->toMatch('/^3\d seconds ago$/');
    });
});

describe('trim_characters()', function () {
    it('leaves short text alone', function () {
        expect(trim_characters('<p>Short text</p>', 0, 50))->toBe('Short text');
    });

    it('starts at a word boundary', function () {
        expect(trim_characters('alpha bravo charlie', 2, 50))->toBe('...bravo charlie');
    });

    it('ends at a word boundary', function () {
        expect(trim_characters('alpha bravo charlie', 0, 16))->toBe('alpha bravo...');
    });

    it('cuts a single long word', function () {
        expect(trim_characters('abcdefghijkl', 0, 8))->toBe('abcde...');
    });
});

describe('filter_user_input()', function () {
    beforeEach(function () {
        $this->previousFilter = $GLOBALS['filter'] ?? null;
        $GLOBALS['filter'] = new lib_filter;
    });

    afterEach(function () {
        $GLOBALS['filter'] = $this->previousFilter;
    });

    it('strips every tag when strict', function () {
        expect(filter_user_input(' <em>Hi</em> <b>there</b> ', 'strict'))->toBe('Hi there');
    });

    it('keeps emphasis in a comment', function () {
        expect(filter_user_input('<em>Hi</em> <strong>you</strong>', 'comment'))
            ->toBe('<em>Hi</em> <strong>you</strong>');
    });
});

describe('prepare_comment_for_display()', function () {
    it('links a short address', function () {
        expect(prepare_comment_for_display('See https://example.org/a'))
            ->toBe('See <a href="https://example.org/a" rel="nofollow">https://example.org/a</a>');
    });

    it('shortens a long address', function () {
        $url = 'https://example.org/'.str_repeat('a', 60);

        expect(prepare_comment_for_display($url))->toBe('<a href="'.$url.'">'.substr($url, 0, 60).'...</a>');
    });

    it('adds a scheme to a www address', function () {
        expect(prepare_comment_for_display('www.example.org'))->toContain('href="http://www.example.org"');
    });

    it('links an email address', function () {
        expect(prepare_comment_for_display('alex@example.org'))
            ->toBe('<a href="mailto:alex@example.org">alex@example.org</a>');
    });

    it('breaks lines', function () {
        expect(prepare_comment_for_display("one\ntwo"))->toBe("one<br>\ntwo");
    });
});

describe('htmlentities_notags()', function () {
    it('encodes entities but not tags', function () {
        expect(htmlentities_notags('<b>Café & "tea"</b>'))->toBe('<b>Caf&eacute; &amp; "tea"</b>');
    });

    it('drops stray Windows-1252 bytes', function () {
        expect(htmlentities_notags("a\x93b"))->toBe('ab');
    });
});

describe('send_template_email()', function () {
    beforeEach(function () {
        $this->previousPage = $GLOBALS['PAGE'] ?? null;
        $GLOBALS['PAGE'] = $this->page = new class
        {
            public array $errors = [];

            public function error_message(string $message): void
            {
                $this->errors[] = $message;
            }
        };
    });

    afterEach(function () {
        $GLOBALS['PAGE'] = $this->previousPage;
    });

    it('reports a missing address', function () {
        send_template_email(['template' => 'password_reset'], []);

        expect($this->page->errors)->toBe(['We need an email address to send to.']);
    });

    it('reports an unknown template', function () {
        send_template_email(['to' => 'alex@example.org', 'template' => '<nope>'], []);

        expect($this->page->errors)->toBe(["Sorry, we could not find the email template '&lt;nope&gt;'."]);
    });

    it('returns false for a bad request', function (array $data) {
        expect(send_template_email($data, []))->toBeFalse();
    })->with([
        'no address' => [['to' => '', 'template' => 'password_reset']],
        'no template' => [['to' => 'alex@example.org', 'template' => 'nope']],
    ]);
});

describe('hidden_form_vars()', function () {
    beforeEach(function () {
        $this->previous = [$GLOBALS['DATA'] ?? null, $GLOBALS['this_page'] ?? null, $_GET];
        $GLOBALS['this_page'] = 'search';
        $GLOBALS['DATA'] = new class
        {
            public function page_metadata(string $page, string $item): array
            {
                return ['s', 'pop'];
            }
        };
        $_GET = ['s' => 'a "b"', 'pop' => '1'];
    });

    afterEach(function () {
        [$GLOBALS['DATA'], $GLOBALS['this_page'], $_GET] = $this->previous;
    });

    it('writes an escaped input per variable', function () {
        ob_start();
        hidden_form_vars(['pop']);

        expect(ob_get_clean())->toBe("<input type=\"hidden\" name=\"s\" value=\"a &quot;b&quot;\">\n");
    });
});

describe('make_ranking()', function () {
    it('adds the ordinal suffix', function (int $rank, string $expected) {
        expect(make_ranking($rank))->toBe($expected);
    })->with([
        [1, '1st'], [2, '2nd'], [3, '3rd'], [4, '4th'],
        [11, '11th'], [12, '12th'], [13, '13th'],
        [21, '21st'], [102, '102nd'], [111, '111th'],
    ]);
});
