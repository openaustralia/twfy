<?php

/**
 * @file
 * The state load commands recording what went wrong with a day. The days are made up, with fictional people.
 */

require_once __DIR__.'/../../../bootstrap.php';

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use OpenAustralia\TWFY\Enums\State;
use OpenAustralia\TWFY\Models\ImportError;
use OpenAustralia\TWFY\NtImport\NtChamber;
use OpenAustralia\TWFY\States\StateMembers;
use OpenAustralia\TWFY\States\StateStint;

uses(TransactionalTestCase::class);

/**
 * Adds the fictional member with NT id 9 to the members files' rows.
 */
function import_errors_spec_member(): void
{
    $id = StateMembers::memberId(State::NorthernTerritory, 9, NtChamber::LegislativeAssembly);
    (new StateMembers(State::NorthernTerritory))->save(new StateStint($id, 9, NtChamber::LegislativeAssembly, '', 'Sam', 'Sample', 'Northpoint', 'Sample Party', '2024-08-24', 'general_election', null, 'still_in_office'));
}

beforeEach(function () {
    twfy_laravel();
    $this->root = sys_get_temp_dir().'/import-errors-spec-'.uniqid();
    $this->day = $this->root.'/nt_legislative_assembly_debates/2026-11-24';
    File::ensureDirectoryExists($this->day);
    $this->save = function (string $speech = '<speech name="Ms SAMPLE" ntid="9"><p>Hello.</p></speech>'): void {
        File::put($this->day.'/event.json', json_encode(['date' => '2026-11-24', 'draft' => false, 'pdf' => 'https://example.org/sample-day.pdf']));
        File::put($this->day.'/day.xml', '<day date="2026-11-24" draft="false"><major>EXAMPLE</major>'.$speech.'</day>');
    };
    $this->load = fn (): int => Artisan::call('hansard:load-nt', ['paths' => [$this->root]]);
    $this->errors = fn (): array => ImportError::where('hdate', '2026-11-24')->where('major', NtChamber::LegislativeAssembly->major())->pluck('message')->all();
});

afterEach(function () {
    File::deleteDirectory($this->root);
});

describe('hansard:load-nt', function () {
    describe('with a speaker not in the files', function () {
        beforeEach(function () {
            ($this->save)();
            $this->exit = ($this->load)();
        });

        it('records who', function () {
            expect(($this->errors)())->toBe(['Speakers not in the members files: 1 (9 Ms SAMPLE)']);
        });

        it('still succeeds', function () {
            expect($this->exit)->toBe(0);
        });

        it('records it as the loader\'s', function () {
            expect(ImportError::where('hdate', '2026-11-24')->value('source'))->toBe('loader');
        });
    });

    describe('with the same day loaded again', function () {
        it('keeps the error', function () {
            ($this->save)();
            ($this->load)();
            ($this->load)();

            expect(($this->errors)())->toHaveCount(1);
        });
    });

    describe('once the speaker is in the files', function () {
        it('clears the error', function () {
            ($this->save)();
            ($this->load)();
            import_errors_spec_member();
            ($this->load)();

            expect(($this->errors)())->toBe([]);
        });
    });

    describe('with a day that fails to load', function () {
        beforeEach(function () {
            ($this->save)('<surprise/>');
            $this->exit = ($this->load)();
        });

        it('records why', function () {
            expect(($this->errors)())->toBe(['Unknown sitting day item: surprise']);
        });

        it('fails the command', function () {
            expect($this->exit)->toBe(1);
        });
    });

    describe('with details it cannot read', function () {
        it('records the day from its folder', function () {
            File::put($this->day.'/event.json', '{');
            ($this->load)();

            expect(($this->errors)())->toHaveCount(1);
        });

        it('ignores a day outside --from', function () {
            File::put($this->day.'/event.json', '{');
            Artisan::call('hansard:load-nt', ['paths' => [$this->root], '--from' => '2026-11-25']);

            expect(($this->errors)())->toBe([]);
        });
    });
});
