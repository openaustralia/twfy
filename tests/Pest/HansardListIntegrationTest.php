<?php

/**
 * @file
 * What HANSARDLIST gives for a search, with a stand-in for Xapian, and for a calendar.
 */

require_once __DIR__ . '/../bootstrap.php';
require_once __DIR__ . '/Support/UrlStandIn.php';
require_once __DIR__ . '/../../www/includes/utility.php';
require_once __DIR__ . '/../../www/includes/easyparliament/hansardlist.php';

use OpenAustralia\TWFY\Models\Epobject;
use OpenAustralia\TWFY\Models\Hansard;

uses(TransactionalTestCase::class);

const SEARCHED_SPEECH_GID = 'uk.org.publicwhip/debate/2026-03-08.900310.1';

beforeEach(function () {
    global $hansardmajors, $SEARCHENGINE;
    include __DIR__ . '/../../www/includes/dbtypes.php';

    $this->previousSearchEngine = $SEARCHENGINE ?? null;
    $SEARCHENGINE = new class() {

        public function query_description_long(): string {
            return 'containing the word budget';
        }

        public function run_count(): int {
            return 1;
        }

        public function run_search(int $first, int $count, string $order): void {
        }

        /**
         * @return list<string>
         */
        public function get_gids(): array {
            return [SEARCHED_SPEECH_GID];
        }

        /**
         * @return list<int>
         */
        public function get_relevances(): array {
            return [88];
        }

        public function position_of_first_word(string $text): int {
            return 0;
        }

        public function highlight(string $text): string {
            return $text;
        }

    };

    $this->addItem = function (int $id, int $htype, string $body): void {
        Epobject::create(['epobject_id' => $id, 'body' => $body, 'type' => 1]);
        Hansard::create([
            'epobject_id' => $id,
            'gid' => "uk.org.publicwhip/debate/2026-03-08.$id.1",
            'htype' => $htype,
            'major' => 1,
            'section_id' => 900300,
            'subsection_id' => 900301,
            'hpos' => $id - 900299,
            'hdate' => '2026-03-08',
        ]);
    };
});

afterEach(function () {
    $GLOBALS['SEARCHENGINE'] = $this->previousSearchEngine;
});

describe('HANSARDLIST::_get_data_by_search()', function () {
    it('names the parent by its headings', function (bool $section, bool $subsection, string $heading) {
        if ($section) {
            ($this->addItem)(900300, 10, 'Bills');
        }
        if ($subsection) {
            ($this->addItem)(900301, 11, 'Second Reading');
        }
        ($this->addItem)(900310, 12, '<p>The budget was introduced.</p>');

        // 'pop' stops the loader logging the query.
        $data = (new DEBATELIST())->_get_data_by_search(['s' => 'budget', 'pop' => 1]);

        expect($data['rows'][0]['parent']['body'])->toBe($heading);
    })->with([
        'both' => [true, true, 'Bills: Second Reading'],
        'no section' => [false, true, 'Second Reading'],
        'no subsection' => [true, false, 'Bills'],
        'neither' => [false, false, ''],
    ]);
});

describe('HANSARDLIST::_get_data_by_calendar()', function () {
    describe('without a page, as in the API', function () {
        beforeEach(function () {
            $this->previousPage = $GLOBALS['this_page'] ?? null;
            $GLOBALS['this_page'] = null;
            set_error_handler(function (int $level, string $message): never {
                throw new ErrorException($message, 0, $level);
            }, E_DEPRECATED);
        });

        afterEach(function () {
            restore_error_handler();
            $GLOBALS['this_page'] = $this->previousPage;
        });

        it('lists a year\'s sitting days', function () {
            // The calendar reads through mysqli, which can't see what Eloquent has yet to commit.
            getSharedTestConnection()->query("INSERT INTO hansard (epobject_id, gid, htype, major, hdate) VALUES (900300, 'uk.org.publicwhip/debate/2026-03-08.900300.1', 10, 1, '2026-03-08')");

            $data = (new DEBATELIST())->_get_data_by_calendar(['year' => '2026']);

            expect($data['years'][2026][3])->toBe([8]);
        });
    });
});
