<?php

require_once __DIR__.'/../bootstrap.php';

use OpenAustralia\TWFY\Alerts\AlertResults;
use OpenAustralia\TWFY\Alerts\ChamberResults;
use OpenAustralia\TWFY\Enums\House;
use OpenAustralia\TWFY\Models\Gidredirect;

uses(TransactionalTestCase::class);

/**
 * An item as the search gives it, said in the House of Representatives unless overridden.
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function alert_results_row(string $gid, array $overrides = []): array
{
    return $overrides + ['gid' => $gid, 'major' => 1, 'hdate' => '2026-10-14', 'hpos' => 1];
}

/**
 * What an alert finds on 15 October 2026, given these search results.
 *
 * @param  list<array<string, mixed>>  $rows
 */
function alert_results_for(array $rows): ?AlertResults
{
    return AlertResults::fromSearch(7, 'tokenexample', 'budget', ['searchdescription' => ' containing the word &quot;budget&quot; ', 'rows' => $rows], '2026-10-15');
}

describe('AlertResults::fromSearch()', function () {
    it('finds nothing when the search does', function () {
        expect(alert_results_for([]))->toBeNull();
    });

    it('describes the alert in plain text', function () {
        expect(alert_results_for([alert_results_row('a')])->description)->toBe('containing the word "budget"');
    });

    it('puts the House of Representatives before the Senate', function () {
        $results = alert_results_for([alert_results_row('a', ['major' => 101]), alert_results_row('b')]);

        expect(array_map(fn (ChamberResults $chamber): House => $chamber->house, $results->chambers))->toBe([House::Representatives, House::Senate]);
    });

    it('shows the newest day first, then the order things were said', function () {
        $results = alert_results_for([
            alert_results_row('older', ['hdate' => '2026-10-13']),
            alert_results_row('second', ['hpos' => 20]),
            alert_results_row('first', ['hpos' => 3]),
        ]);

        expect(array_column($results->chambers[0]->shown, 'gid'))->toBe(['first', 'second', 'older']);
    });

    describe('with four items from one house', function () {
        beforeEach(function () {
            $this->chamber = alert_results_for(array_map(alert_results_row(...), ['a', 'b', 'c', 'd']))->chambers[0];
        });

        it('shows three', function () {
            expect($this->chamber->shown)->toHaveCount(3);
        });

        it('counts all four', function () {
            expect($this->chamber->total)->toBe(4);
        });

        it('says there are more', function () {
            expect($this->chamber->hasMore())->toBeTrue();
        });
    });

    it('has no more to say about three items', function () {
        expect(alert_results_for(array_map(alert_results_row(...), ['a', 'b', 'c']))->chambers[0]->hasMore())->toBeFalse();
    });

    it('leaves out an item', function (array $overrides) {
        expect(alert_results_for([alert_results_row('a', $overrides)]))->toBeNull();
    })->with([
        'from a debate over 8 weeks old' => [['hdate' => '2026-08-19']],
        'from a state parliament' => [['major' => 200]],
    ]);

    it('leaves out an old item that has moved', function () {
        Gidredirect::insert(['gid_from' => 'uk.org.publicwhip/debate/old', 'gid_to' => 'uk.org.publicwhip/debate/moved', 'hdate' => '2026-10-14', 'major' => 1]);

        expect(alert_results_for([alert_results_row('moved')]))->toBeNull();
    });
});
