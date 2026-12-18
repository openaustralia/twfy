<?php

/**
 * @file
 * Keeping what the debates pages work out from the hansard table until it changes. The debates are made up.
 */

require_once __DIR__ . '/../../bootstrap.php';

use Illuminate\Support\Carbon;
use OpenAustralia\TWFY\Debates\HansardCache;
use OpenAustralia\TWFY\Models\Epobject;
use OpenAustralia\TWFY\Models\Hansard;

uses(TransactionalTestCase::class);

/**
 * Saves an item on a made-up day.
 */
function hansard_cache_spec_item(string $gid): Hansard {
    $text = Epobject::create(['title' => '', 'body' => 'Made-up words', 'type' => 1]);
    return Hansard::create([
        'epobject_id' => $text->epobject_id,
        'gid' => 'uk.org.publicwhip/debate/' . $gid,
        'htype' => 12,
        'speaker_id' => 0,
        'major' => 1,
        'minor' => 0,
        'section_id' => 0,
        'subsection_id' => 0,
        'hpos' => 1,
        'hdate' => '2036-03-04',
        'source_url' => '',
        'proof' => false,
    ]);
}

describe('HansardCache', function () {
    beforeEach(function () {
        $this->item = hansard_cache_spec_item('2036-03-04.1.1');
        $this->builds = 0;
        $this->remember = fn (): mixed => HansardCache::remember('hansard.spec', function (): string {
            $this->builds++;
            return 'built';
        });
    });

    afterEach(function () {
        Carbon::setTestNow();
    });

    describe('remember()', function () {
        it('returns the value built', function () {
            expect(($this->remember)())->toBe('built');
        });

        it('builds the value once', function () {
            ($this->remember)();
            ($this->remember)();
            expect($this->builds)->toBe(1);
        });

        it('builds it again after a load', function () {
            ($this->remember)();
            hansard_cache_spec_item('2036-03-04.1.2');
            ($this->remember)();
            expect($this->builds)->toBe(2);
        });

        it('builds it again after a change', function () {
            ($this->remember)();
            $this->item->forceFill(['modified' => Carbon::now()->addHour()])->save();
            ($this->remember)();
            expect($this->builds)->toBe(2);
        });

        it('builds it again the next day', function () {
            ($this->remember)();
            Carbon::setTestNow(Carbon::tomorrow());
            ($this->remember)();
            expect($this->builds)->toBe(2);
        });
    });
});
