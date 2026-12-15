<?php

/**
 * @file
 * Writing Hansard into a Xapian search index. Uses made-up debates, and skips where PHP has no Xapian extension.
 */

require_once __DIR__ . '/../../bootstrap.php';

use OpenAustralia\TWFY\Models\Epobject;
use OpenAustralia\TWFY\Models\Hansard;
use OpenAustralia\TWFY\Models\Indexbatch;
use OpenAustralia\TWFY\Models\Member;
use OpenAustralia\TWFY\Search\SearchIndexer;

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
