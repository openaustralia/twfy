<?php

/**
 * @file
 * Writing Hansard into a Xapian search index. Uses made-up debates, and skips where PHP has no Xapian extension.
 */

require_once __DIR__ . '/../../bootstrap.php';

use Illuminate\Support\Facades\Artisan;
use OpenAustralia\TWFY\Models\Epobject;
use OpenAustralia\TWFY\Models\Hansard;
use OpenAustralia\TWFY\Models\Indexbatch;
use OpenAustralia\TWFY\Models\Member;
use OpenAustralia\TWFY\Search\SearchIndexer;
use OpenAustralia\TWFY\Search\UseOverTime;

uses(TransactionalTestCase::class);

/**
 * Saves an item said on a made-up day, and returns it.
 *
 * @param array<string, mixed> $row
 *   Columns to set beyond the defaults.
 */
function search_indexer_spec_item(string $gid, string $body, array $row = []): Hansard {
    $text = Epobject::create(['title' => '', 'body' => $body, 'type' => 1]);

    return Hansard::create($row + [
        'epobject_id' => $text->epobject_id,
        'gid' => 'uk.org.publicwhip/' . $gid,
        'htype' => 12,
        'speaker_id' => 0,
        'major' => 1,
        'minor' => 0,
        'section_id' => 0,
        'subsection_id' => 0,
        'hpos' => 1,
        'hdate' => '2036-03-04',
        'htime' => null,
        'source_url' => '',
        'proof' => false,
    ]);
}

/**
 * The document the index holds for a gid, or null.
 */
function search_indexer_spec_document(string $path, string $gid): ?XapianDocument {
    $database = new XapianDatabase($path);
    $postings = $database->postlist_begin($gid);
    return $postings->equals($database->postlist_end($gid)) ? null : $database->get_document($postings->get_docid());
}

/**
 * The terms of a document.
 *
 * @return list<string>
 *   The terms.
 */
function search_indexer_spec_terms(XapianDocument $document): array {
    $terms = [];
    $end = $document->termlist_end();
    for ($term = $document->termlist_begin(); !$term->equals($end); $term->next()) {
        $terms[] = $term->get_term();
    }
    return $terms;
}

describe('SearchIndexer', function () {
    beforeEach(function () {
        if (!class_exists('XapianWritableDatabase')) {
            $this->markTestSkipped('PHP has no Xapian extension here');
        }
        $this->path = sys_get_temp_dir() . '/search-indexer-spec-' . bin2hex(random_bytes(4));
        Member::create(['member_id' => 900001, 'house' => 1, 'title' => '', 'first_name' => 'Sam', 'last_name' => 'Sample', 'constituency' => 'Testville', 'party' => 'Example Party', 'entered_house' => '2034-01-01', 'left_house' => '9999-12-31', 'person_id' => 900100]);
        $this->bill = search_indexer_spec_item('debate/2036-03-04.3.1', 'Made-up Bill 2036', ['htype' => 10, 'hpos' => 1]);
        search_indexer_spec_item('debate/2036-03-04.3.2', '<p>I move that the bill be read a second time.</p>', ['speaker_id' => 900001, 'hpos' => 2, 'htime' => '10:24:00', 'section_id' => $this->bill->epobject_id]);
        search_indexer_spec_item('nswla/2036-03-04.1.1', 'A made-up state bill', ['major' => 201]);
        search_indexer_spec_item('ntla/2036-03-04.1.1', 'A territory not loaded yet', ['major' => 501]);
        $this->index = function (): int {
            return SearchIndexer::open($this->path)->index(SearchIndexer::items(), function (string $day, int $count): void {
            });
        };
    });

    afterEach(function () {
        if (isset($this->path) && is_dir($this->path)) {
            array_map('unlink', glob($this->path . '/*'));
            rmdir($this->path);
        }
    });

    describe('index()', function () {
        it('counts the items written', function () {
            expect(($this->index)())->toBe(3);
        });

        it('keeps the gid as the data', function () {
            ($this->index)();
            expect(search_indexer_spec_document($this->path, 'debate/2036-03-04.3.2')->get_data())->toBe('debate/2036-03-04.3.2');
        });

        it('indexes the words', function () {
            ($this->index)();
            expect(search_indexer_spec_terms(search_indexer_spec_document($this->path, 'debate/2036-03-04.3.2')))->toContain('read', 'second');
        });

        it('names the speaker', function () {
            ($this->index)();
            expect(search_indexer_spec_terms(search_indexer_spec_document($this->path, 'debate/2036-03-04.3.2')))->toContain('speaker:900100');
        });

        it('names no speaker for a heading', function () {
            ($this->index)();
            expect(search_indexer_spec_terms(search_indexer_spec_document($this->path, 'debate/2036-03-04.3.1')))->toContain('speaker:none');
        });

        it('keeps the party, lower case', function () {
            ($this->index)();
            expect(search_indexer_spec_document($this->path, 'debate/2036-03-04.3.2')->get_value(5))->toBe('example party');
        });

        it('groups an item by its page', function () {
            ($this->index)();
            expect(search_indexer_spec_document($this->path, 'debate/2036-03-04.3.2')->get_value(7))->toBe($this->bill->epobject_id . ':' . ($this->bill->epobject_id + 1));
        });

        it('records the batch', function () {
            ($this->index)();
            expect(Indexbatch::query()->max('indexbatch_id'))->toBeGreaterThan(0);
        });

        it('names a federal parliament', function () {
            ($this->index)();
            expect(search_indexer_spec_terms(search_indexer_spec_document($this->path, 'debate/2036-03-04.3.1')))->toContain('parliament:federal');
        });

        it('names a state parliament', function () {
            ($this->index)();
            expect(search_indexer_spec_terms(search_indexer_spec_document($this->path, 'nswla/2036-03-04.1.1')))->toContain('parliament:nsw');
        });

        it('keeps the parliament to count by', function () {
            ($this->index)();
            expect(search_indexer_spec_document($this->path, 'nswla/2036-03-04.1.1')->get_value(8))->toBe('nsw');
        });

        it('leaves out a house not loaded', function () {
            ($this->index)();
            expect(search_indexer_spec_document($this->path, 'ntla/2036-03-04.1.1'))->toBeNull();
        });

        it('replaces an item indexed before', function () {
            ($this->index)();
            ($this->index)();
            expect((new XapianDatabase($this->path))->get_doccount())->toBe(3);
        });
    });

    describe('check()', function () {
        it('removes an item no longer there', function () {
            ($this->index)();
            $this->bill->delete();
            SearchIndexer::open($this->path)->check();
            expect(search_indexer_spec_document($this->path, 'debate/2036-03-04.3.1'))->toBeNull();
        });

        it('lists an item missing from it', function () {
            ($this->index)();
            search_indexer_spec_item('debate/2036-03-04.3.3', 'Later words', ['hpos' => 3]);
            expect(SearchIndexer::open($this->path)->check()['missing'])->toBe(['debate/2036-03-04.3.3']);
        });
    });
});

describe('search:index', function () {
    beforeEach(function () {
        if (!class_exists('XapianWritableDatabase')) {
            $this->markTestSkipped('PHP has no Xapian extension here');
        }
        $this->path = sys_get_temp_dir() . '/search-index-command-spec-' . bin2hex(random_bytes(4));
        $this->bill = search_indexer_spec_item('debate/2036-03-04.3.1', 'Made-up Bill 2036', ['htype' => 10]);
        search_indexer_spec_item('debate/2036-03-05.3.1', 'Another made-up day', ['hdate' => '2036-03-05']);
        search_indexer_spec_item('nswla/2036-03-04.1.1', 'A made-up state bill', ['major' => 201]);
        $this->run = fn (array $options = []): int => Artisan::call('search:index', $options + ['--db' => $this->path]);
    });

    afterEach(function () {
        if (isset($this->path) && is_dir($this->path)) {
            array_map('unlink', glob($this->path . '/*'));
            rmdir($this->path);
        }
        if (isset($this->path) && is_file($this->path . '-lastupdated')) {
            unlink($this->path . '-lastupdated');
        }
    });

    it('needs an index folder', function () {
        expect(Artisan::call('search:index'))->toBe(1);
    })->skip(defined('XAPIANDB') && XAPIANDB, 'XAPIANDB is set here');

    it('indexes everything', function () {
        ($this->run)();
        expect(Artisan::output())->toContain('Indexed 3 items.');
    });

    it('indexes from a day', function (string $option, string $day, int $count) {
        ($this->run)([$option => $day]);
        expect(Artisan::output())->toContain("Indexed {$count} items.");
    })->with([
        'from' => ['--from', '2036-03-05', 1],
        'to' => ['--to', '2036-03-04', 2],
    ]);

    it('indexes one house', function () {
        ($this->run)(['--major' => 201]);
        expect(Artisan::output())->toContain('Indexed 1 items.');
    });

    it('records when it started', function () {
        ($this->run)(['--since-file' => $this->path . '-lastupdated']);
        expect(file_get_contents($this->path . '-lastupdated'))->toMatch('/^\d+$/');
    });

    it('skips what has not changed since', function () {
        file_put_contents($this->path . '-lastupdated', (string) (time() + 3600));
        ($this->run)(['--since-file' => $this->path . '-lastupdated']);
        expect(Artisan::output())->toContain('Indexed 0 items.');
    });

    describe('with --since-file while a load runs', function () {
        beforeEach(function () {
            $this->file = $this->path . '-lastupdated';
            $dsn = sprintf('mysql:host=%s;port=%s;dbname=%s', getenv('DB_HOST') ?: '127.0.0.1', getenv('DB_PORT') ?: '3306', getenv('DB_NAME'));
            $this->other = new PDO($dsn, (string) getenv('DB_USER'), (string) getenv('DB_PASSWORD'));
            $this->other->query("SELECT GET_LOCK(CONCAT('hansard-load:', DATABASE()), 0)");
        });

        afterEach(function () {
            $this->other->query("SELECT RELEASE_LOCK(CONCAT('hansard-load:', DATABASE()))");
            $this->other = null;
        });

        it('fails', function () {
            expect(($this->run)(['--since-file' => $this->file]))->toBe(1);
        });

        it('leaves the marker unwritten', function () {
            ($this->run)(['--since-file' => $this->file]);
            expect(is_file($this->file))->toBeFalse();
        });
    });

    describe('with --since-file and no load', function () {
        it('gives the lock back', function () {
            ($this->run)(['--since-file' => $this->path . '-lastupdated']);
            // A second connection, as MySQL lets the one that holds a named lock take it again.
            $dsn = sprintf('mysql:host=%s;port=%s;dbname=%s', getenv('DB_HOST') ?: '127.0.0.1', getenv('DB_PORT') ?: '3306', getenv('DB_NAME'));
            $other = new PDO($dsn, (string) getenv('DB_USER'), (string) getenv('DB_PASSWORD'));
            expect((int) $other->query("SELECT GET_LOCK(CONCAT('hansard-load:', DATABASE()), 0)")->fetchColumn())->toBe(1);
        });
    });

    describe('with --check', function () {
        it('removes an item no longer there', function () {
            ($this->run)();
            $this->bill->delete();
            ($this->run)(['--check' => true]);
            expect(Artisan::output())->toContain('Removed debate/2036-03-04.3.1');
        });

        it('fails when an item is missing', function () {
            ($this->run)(['--major' => 201]);
            expect(($this->run)(['--check' => true]))->toBe(1);
        });
    });
});

describe('UseOverTime', function () {
    beforeEach(function () {
        if (!class_exists('XapianWritableDatabase')) {
            $this->markTestSkipped('PHP has no Xapian extension here');
        }
        $this->path = sys_get_temp_dir() . '/use-over-time-spec-' . bin2hex(random_bytes(4));
        search_indexer_spec_item('debate/2036-03-04.3.1', 'Made-up Bill 2036');
        search_indexer_spec_item('debate/2036-10-01.3.1', 'A made-up spring day', ['hdate' => '2036-10-01']);
        search_indexer_spec_item('debate/2009-05-01.3.1', 'Too long ago', ['hdate' => '2009-05-01']);
        SearchIndexer::open($this->path)->index(SearchIndexer::items(), function (string $day, int $count): void {
        });
        $this->count = fn (XapianQuery $query): array => UseOverTime::count(new XapianDatabase($this->path), $query);
    });

    afterEach(function () {
        if (isset($this->path) && is_dir($this->path)) {
            array_map('unlink', glob($this->path . '/*'));
            rmdir($this->path);
        }
    });

    describe('count()', function () {
        it('counts each third of a year', function () {
            expect(($this->count)(new XapianQuery('major:1')))->toBe(['2036-1' => 1, '2036-2' => 0, '2036-3' => 1]);
        });

        it('counts nothing without a match', function () {
            expect(($this->count)(new XapianQuery('nosuchterm')))->toBe([]);
        });
    });
});
