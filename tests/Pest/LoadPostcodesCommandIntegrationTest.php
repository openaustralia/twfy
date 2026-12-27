<?php

/**
 * @file
 * The command that loads the postcode to electorate list. The electorates and people are made up.
 */

require_once __DIR__.'/../bootstrap.php';
require_once __DIR__.'/Support/MemberFixtures.php';

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use OpenAustralia\TWFY\Models\Member;
use OpenAustralia\TWFY\Models\PostcodeLookup;

uses(TransactionalTestCase::class);

beforeEach(function () {
    Member::query()->where('house', 1)->delete();
    PostcodeLookup::query()->delete();
    MemberFixtures::term(97501, ['constituency' => 'Test Ville']);
    MemberFixtures::term(97502, ['constituency' => "O'Example"]);
    MemberFixtures::term(97503, ['constituency' => 'Old Ville', 'left_house' => '2010-08-21', 'left_reason' => 'retired']);
    PostcodeLookup::query()->insert(['postcode' => '9999', 'name' => 'Test Ville']);
    $this->file = sys_get_temp_dir().'/postcodes-command-'.uniqid().'.csv';
    $this->run = function (string $lines, array $options = []): int {
        File::put($this->file, $lines);

        return Artisan::call('postcodes:load', ['file' => $this->file] + $options);
    };
});

afterEach(function () {
    if (File::exists($this->file)) {
        File::delete($this->file);
    }
});

describe('postcodes:load', function () {
    describe('with a good file', function () {
        beforeEach(function () {
            $this->exit = ($this->run)("postcode,electorate\n9990,Test Ville\n9991,Test Ville\n9991,O'Example\n9992,Old Ville\n");
        });

        it('succeeds', function () {
            expect($this->exit)->toBe(0);
        });

        it('replaces the list', function () {
            expect(PostcodeLookup::query()->orderBy('postcode')->orderBy('name')->get(['postcode', 'name'])->map(fn ($row) => "$row->postcode $row->name")->all())
                ->toBe(['9990 Test Ville', '9991 O\'Example', '9991 Test Ville', '9992 Old Ville']);
        });

        it('names each electorate', function () {
            expect(Artisan::output())->toContain('Test Ville', '2 postcodes');
        });
    });

    describe('with --dry-run', function () {
        it('changes nothing', function () {
            ($this->run)("postcode,electorate\n9990,Test Ville\n9991,O'Example\n", ['--dry-run' => true]);
            expect(PostcodeLookup::query()->pluck('postcode')->all())->toBe(['9999']);
        });
    });

    describe('with a mistake', function () {
        it('fails', function (string $lines) {
            expect(($this->run)($lines))->toBe(1);
        })->with([
            'an electorate nobody sat for' => "postcode,electorate\n9990,Test Ville\n9991,O'Example\n9992,Nowhere\n",
            'a sitting electorate left out' => "postcode,electorate\n9990,Test Ville\n",
            'no header' => "9990,Test Ville\n9991,O'Example\n",
            'a bad postcode' => "postcode,electorate\n99,Test Ville\n9991,O'Example\n",
            'no postcodes' => "postcode,electorate\n",
        ]);

        it('changes nothing', function () {
            ($this->run)("postcode,electorate\n9990,Test Ville\n9992,Nowhere\n");
            expect(PostcodeLookup::query()->pluck('postcode')->all())->toBe(['9999']);
        });
    });

    describe('with no Representatives sitting', function () {
        beforeEach(function () {
            MemberFixtures::term(97504, ['house' => 2, 'constituency' => 'Test State']);
            Member::query()->whereIn('member_id', [97501, 97502])->update(['left_house' => '2020-01-01', 'left_reason' => 'retired']);
            $this->exit = ($this->run)("postcode,electorate\n9992,Old Ville\n");
        });

        it('fails', function () {
            expect($this->exit)->toBe(1);
        });

        it('changes nothing', function () {
            expect(PostcodeLookup::query()->pluck('postcode')->all())->toBe(['9999']);
        });
    });

    describe('without the file', function () {
        it('fails', function () {
            expect(Artisan::call('postcodes:load', ['file' => '/nonexistent/postcodes.csv']))->toBe(1);
        });
    });
});
