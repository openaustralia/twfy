<?php

/**
 * @file
 * The popular searches that SEARCHLOG lists. Uses a fictional member and search.
 */

require_once __DIR__.'/../../bootstrap.php';
require_once __DIR__.'/../../../www/includes/utility.php';
require_once __DIR__.'/../../../www/includes/easyparliament/searchlog.php';

use OpenAustralia\TWFY\Models\Member;

uses(TransactionalTestCase::class);

describe('SEARCHLOG::popular_recent()', function () {
    beforeEach(function () {
        $_SERVER['REMOTE_ADDR'] = '127.0.0.1';
        Member::create(['member_id' => 940011, 'person_id' => 940011, 'house' => 1, 'first_name' => 'Pat', 'last_name' => 'O&rsquo;Example']);

        // Its constructor needs the URL class, which specs don't load.
        $log = (new ReflectionClass(SEARCHLOG::class))->newInstanceWithoutConstructor();
        (new ReflectionProperty(SEARCHLOG::class, 'SEARCHURL'))->setValue($log, new class
        {
            public function insert(array $params): void {}

            public function generate(): string
            {
                return '/search/';
            }
        });
        $log->add(['query' => '<b>budget</b> speaker:940011', 'page' => 1, 'hits' => 5]);
        $this->search = $log->popular_recent(1)[0];
    });

    it('names a search by its words and speaker', function () {
        expect($this->search['visible_name'])->toBe('<b>budget</b> by Pat O’Example');
    });

    it('escapes the name in the link', function () {
        expect($this->search['display'])->toBe('<a href="/search/">&lt;b&gt;budget&lt;/b&gt; by Pat O’Example</a>');
    });
});
