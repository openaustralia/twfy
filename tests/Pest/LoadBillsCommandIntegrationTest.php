<?php

/**
 * @file
 * The command that loads the bills Hansard names. The bills and debates are made up.
 */

require_once __DIR__.'/../bootstrap.php';

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use OpenAustralia\TWFY\Models\Bills;
use OpenAustralia\TWFY\Models\Hansard;

uses(TransactionalTestCase::class);

/**
 * A heading's gid: item $number of a day.
 */
function bills_gid(string $house, string $date, int $number): string
{
    return 'uk.org.publicwhip/'.($house === 'senate' ? 'lords' : 'debate')."/$date.$number.1";
}

beforeEach(function () {
    Bills::query()->delete();
    $this->directory = sys_get_temp_dir().'/bills-command-'.uniqid();
    File::makeDirectory("$this->directory/representatives_debates", recursive: true);
    File::makeDirectory("$this->directory/senate_debates");

    // Writes a day's XML, where each heading names the given bills as [id => title], and stores its headings.
    $this->day = function (string $house, string $date, array $headings, bool $stored = true): void {
        $xml = '';
        foreach ($headings as $index => $bills) {
            $gid = bills_gid($house, $date, $index + 1);
            $xml .= "<minor-heading id=\"$gid\">Second Reading</minor-heading>";
            $named = '';
            foreach ($bills as $id => $title) {
                $named .= "<bill id=\"$id\" url=\"https://example.invalid/$id\">$title</bill>";
            }
            $xml .= $named === '' ? '' : "<bills>$named</bills><division><bills>$named</bills></division>";
            if ($stored) {
                Hansard::query()->firstOrCreate(['gid' => $gid], [
                    'epobject_id' => 9700000 + Hansard::query()->where('epobject_id', '>=', 9700000)->count(),
                    'htype' => 11, 'major' => $house === 'senate' ? 101 : 1, 'hdate' => $date,
                ]);
            }
        }
        File::put("$this->directory/{$house}_debates/$date.xml", "<debates>$xml</debates>");
    };
    $this->run = fn (array $options = []): int => Artisan::call('bills:load', ['directory' => $this->directory] + $options);
    $this->debates = fn (string $id): array => Bills::query()->firstWhere('source_id', $id)?->debates()->orderBy('gid')->pluck('gid')->all() ?? [];
});

afterEach(function () {
    File::deleteDirectory($this->directory);
});

describe('bills:load', function () {
    describe('with a debate on a bill', function () {
        beforeEach(function () {
            ($this->day)('representatives', '2024-03-19', [[], ['R9001' => 'FICTIONAL BILL 2024']]);
            $this->exit = ($this->run)();
        });

        it('succeeds', function () {
            expect($this->exit)->toBe(0);
        });

        it('saves the bill', function () {
            expect(Bills::query()->get(['parliament', 'source_id', 'title', 'url'])->toArray())->toBe([[
                'parliament' => 'federal', 'source_id' => 'r9001', 'title' => 'Fictional Bill 2024', 'url' => 'https://example.invalid/R9001',
            ]]);
        });

        it('links it to its own heading', function () {
            expect(($this->debates)('r9001'))->toBe([bills_gid('representatives', '2024-03-19', 2)]);
        });
    });

    it('links a debate to all its bills', function () {
        ($this->day)('representatives', '2024-03-19', [['r9001' => 'Fictional Bill', 'r9002' => 'Fictional Levy Bill']]);
        ($this->run)();
        expect([($this->debates)('r9001'), ($this->debates)('r9002')])->each->toBe([bills_gid('representatives', '2024-03-19', 1)]);
    });

    it('keeps one bill for both houses', function () {
        ($this->day)('representatives', '2024-03-19', [['R9001' => 'Fictional Bill']]);
        ($this->day)('senate', '2024-03-20', [['r9001' => 'Fictional Bill']]);
        ($this->run)();
        expect(($this->debates)('r9001'))->toBe([bills_gid('representatives', '2024-03-19', 1), bills_gid('senate', '2024-03-20', 1)]);
    });

    it('keeps the newest title', function () {
        ($this->day)('representatives', '2007-02-07', [['r9001' => 'Fictional Bill 2007']]);
        ($this->day)('senate', '2006-12-07', [['r9001' => 'Fictional Bill 2006']]);
        ($this->run)();
        expect(Bills::query()->value('title'))->toBe('Fictional Bill 2007');
    });

    it('goes back to an earlier title', function () {
        ($this->day)('representatives', '2024-03-19', [['r9001' => 'Fictional Bill']]);
        ($this->day)('senate', '2024-03-20', [['r9001' => 'Draft Title Bill']]);
        ($this->run)();
        ($this->day)('senate', '2024-03-20', [[]]);
        ($this->run)();
        expect(Bills::query()->value('title'))->toBe('Fictional Bill');
    });

    describe('with a day loaded before', function () {
        beforeEach(function () {
            ($this->day)('representatives', '2024-03-19', [['r9001' => 'Fictional Bill'], ['r9002' => 'Other Bill']]);
            ($this->run)();
        });

        it('makes no second copy', function () {
            ($this->run)();
            expect([Bills::query()->count(), ($this->debates)('r9001')])->toBe([2, [bills_gid('representatives', '2024-03-19', 1)]]);
        });

        it('removes links the day no longer has', function () {
            ($this->day)('representatives', '2024-03-19', [['r9001' => 'Fictional Bill'], ['r9001' => 'Fictional Bill']]);
            ($this->run)();
            expect(($this->debates)('r9002'))->toBe([]);
        });

        it('keeps its links when given other XML', function () {
            File::put("$this->directory/representatives_debates/2024-03-19.xml", '<hansard><debate/></hansard>');
            ($this->run)();
            expect(($this->debates)('r9001'))->toBe([bills_gid('representatives', '2024-03-19', 1)]);
        });

        it('drops the link when a heading is deleted', function () {
            Hansard::query()->where('gid', bills_gid('representatives', '2024-03-19', 1))->delete();
            expect(($this->debates)('r9001'))->toBe([]);
        });
    });

    it('loads only the days asked for', function () {
        foreach (['2024-03-18', '2024-03-19', '2024-03-20'] as $index => $date) {
            ($this->day)('senate', $date, [["s900$index" => "Bill $index"]]);
        }
        ($this->run)(['--from' => '2024-03-19', '--to' => '2024-03-19']);
        expect(Bills::query()->pluck('source_id')->all())->toBe(['s9001']);
    });

    it('warns of headings not loaded yet', function () {
        ($this->day)('senate', '2024-03-19', [['s9001' => 'Fictional Bill']], stored: false);
        ($this->run)();
        expect(Artisan::output())->toContain('1 headings are not in the database');
    });

    describe('with a file it cannot read', function () {
        beforeEach(function () {
            File::put("$this->directory/representatives_debates/2024-03-18.xml", '<debates>');
            ($this->day)('representatives', '2024-03-19', [['r9001' => 'Fictional Bill']]);
            $this->exit = ($this->run)();
        });

        it('fails', function () {
            expect($this->exit)->toBe(1);
        });

        it('loads the other days', function () {
            expect(Bills::query()->pluck('source_id')->all())->toBe(['r9001']);
        });
    });

    it('fails without the folders', function () {
        File::deleteDirectory("$this->directory/senate_debates");
        expect(($this->run)())->toBe(1);
    });
});
