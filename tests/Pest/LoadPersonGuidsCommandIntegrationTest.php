<?php

/**
 * @file
 * The command that loads the parser's permanent person ids. The people are made up.
 */

require_once __DIR__.'/../bootstrap.php';

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use OpenAustralia\TWFY\Models\PersonGuid;

uses(TransactionalTestCase::class);

/**
 * A made-up permanent id, the same each time for a number.
 */
function load_guids_spec_guid(int $number): string
{
    return PersonGuid::PREFIX.sprintf('00000000-0000-4000-8000-%012d', $number);
}

beforeEach(function () {
    $this->directory = sys_get_temp_dir().'/person-guids-command-'.uniqid();
    File::ensureDirectoryExists($this->directory);
    // Ids 1 to 3 are a federal member, a NSW member and someone in both parliaments. 4 became 5, which became 3.
    $this->people = ['federal,7' => 1, 'NSW,7' => 2, 'federal,555' => 3, 'NSW,8' => 3];
    $this->redirects = [4 => 5, 5 => 3];
    $this->run = function (): int {
        $people = "guid,parliament,id,name\n";
        foreach ($this->people as $who => $number) {
            $people .= load_guids_spec_guid($number).",$who,Ada Example\n";
        }
        $redirects = "old guid,new guid\n";
        foreach ($this->redirects as $old => $new) {
            $redirects .= load_guids_spec_guid($old).','.load_guids_spec_guid($new)."\n";
        }
        File::put($this->directory.'/person-guids.csv', $people);
        File::put($this->directory.'/person-guid-redirects.csv', $redirects);
        File::put($this->directory.'/person-links.csv', "person id,state,state id,name,source\n10555,NSW,8,Ada Example,\n");

        return Artisan::call('hansard:load-person-guids', ['directory' => $this->directory]);
    };
    $this->stored = fn (): array => PersonGuid::orderBy('guid')->get()->map(fn (PersonGuid $row): array => [$row->guid, $row->person_id, $row->replaced_by])->all();
});

afterEach(function () {
    File::deleteDirectory($this->directory);
});

describe('hansard:load-person-guids', function () {
    it('saves who each id stands for', function () {
        ($this->run)();

        expect(($this->stored)())->toBe([
            [load_guids_spec_guid(1), 10007, null],
            [load_guids_spec_guid(2), 3000007, null],
            [load_guids_spec_guid(3), 10555, null],
            [load_guids_spec_guid(4), 10555, load_guids_spec_guid(3)],
            [load_guids_spec_guid(5), 10555, load_guids_spec_guid(3)],
        ]);
    });

    it('removes an id that has left the files', function () {
        ($this->run)();
        unset($this->people['NSW,7']);
        ($this->run)();

        expect(PersonGuid::find(load_guids_spec_guid(2)))->toBeNull();
    });

    describe('with a mistake in a file', function () {
        it('says where and changes nothing', function (array $people, array $redirects, string $message) {
            ($this->run)();
            $before = ($this->stored)();
            $this->people = $people + $this->people;
            $this->redirects = $redirects + $this->redirects;

            expect([($this->run)(), ($this->stored)()])->toBe([1, $before])
                ->and(preg_replace('/\s+/', ' ', Artisan::output()))->toContain($message);
        })->with([
            'an unknown parliament' => [['qld,1' => 6], [], "'qld' is not federal or a state"],
            'one id for two people' => [['federal,8' => 1], [], 'do not match an earlier line'],
            'two ids for one person' => [['NSW,8' => 6], [], 'do not match an earlier line'],
            'a replaced id still in use' => [[], [1 => 3], 'is still in person-guids.csv'],
            'a replacement nobody has' => [[], [5 => 6], 'which is not in person-guids.csv'],
            'ids that replace each other' => [[], [5 => 4], 'which is not in person-guids.csv'],
        ]);
    });

    it('keeps the stored ids when a file lists nobody', function () {
        ($this->run)();
        $this->people = [];
        ($this->run)();

        expect(PersonGuid::count())->toBe(5);
    });
});
