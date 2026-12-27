<?php

/**
 * @file
 * The sitting days HANSARDLIST gives for a calendar. ApiFixtures commits its rows, so the calendar's own connection
 * can read them.
 */

require_once __DIR__.'/../PageRenderingIntegrationTestCase.php';
require_once __DIR__.'/Support/ApiFixtures.php';
require_once __DIR__.'/Support/UrlStandIn.php';
require_once __DIR__.'/../../www/includes/utility.php';
require_once __DIR__.'/../../www/includes/easyparliament/hansardlist.php';

uses(PageRenderingIntegrationTestCase::class);

beforeAll(fn () => ApiFixtures::create());
afterAll(fn () => ApiFixtures::remove());

describe('HANSARDLIST::_get_data_by_calendar()', function () {
    describe('without a page, as in the API', function () {
        beforeEach(function () {
            global $hansardmajors;
            include __DIR__.'/../../www/includes/dbtypes.php';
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
            $data = (new DEBATELIST)->_get_data_by_calendar(['year' => '2026']);

            expect($data['years'][2026][3])->toContain((int) substr(ApiFixtures::DATE, -2));
        });
    });
});
