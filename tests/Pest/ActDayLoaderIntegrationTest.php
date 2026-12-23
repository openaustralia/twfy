<?php

/**
 * @file
 * Loading a saved ACT sitting day into the database. The day is made up, with fictional people.
 */

require_once __DIR__ . '/../bootstrap.php';

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use OpenAustralia\TWFY\ActImport\ActChamber;
use OpenAustralia\TWFY\Enums\HansardType;
use OpenAustralia\TWFY\Enums\State;
use OpenAustralia\TWFY\Models\Hansard;
use OpenAustralia\TWFY\States\PdfDayLoader;
use OpenAustralia\TWFY\States\StateMembers;
use OpenAustralia\TWFY\States\StateStint;
use OpenAustralia\TWFY\XmlImport\HansardRowWriter;
use OpenAustralia\TWFY\XmlImport\Messages;

uses(TransactionalTestCase::class);

const ACT_LOADER_DATE = '2026-12-03';

/**
 * A fictional day, as fetch-act.rb writes day.xml: the opening, a question, an answer by someone not matched, and a
 * division.
 */
function act_loader_day(string $date = ACT_LOADER_DATE, string $extra = '', string $draft = 'false'): string {
    return <<<XML
      <?xml version="1.0" encoding="UTF-8"?>
      <day date="$date" draft="$draft">
        <procedural><p>The Assembly met at 10 am.</p></procedural>
        <major>Questions without notice</major>
        <minor>Example roads</minor>
        <speech kind="speech" label="MS SAMPLE (Examplebrook) (2.01):" name="MS SAMPLE" role="(Examplebrook)" time="2.01" actid="9"><p>Will the minister act &amp; soon?</p></speech>
        <speech kind="answer" label="MR VISITOR (in reply):" name="MR VISITOR" role="(in reply)"><p>Yes.</p></speech>
        <division><ayes><member actid="9">Ms Sample</member><member>Mr Visitor</member></ayes><noes/></division>
        $extra
      </day>
      XML;
}

/**
 * Saves a day like fetch-act.rb does.
 */
function act_loader_save_day(string $directory, string $xml, bool $draft = false, string $date = ACT_LOADER_DATE): void {
    File::ensureDirectoryExists($directory);
    File::put($directory . '/event.json', json_encode(['date' => $date, 'draft' => $draft, 'pdf' => 'https://example.org/sample-day.pdf']));
    File::put($directory . '/day.xml', $xml);
}

beforeEach(function () {
    $this->directory = sys_get_temp_dir() . '/act-loader-spec-' . uniqid();
    $this->loader = new PdfDayLoader(new HansardRowWriter(new Messages(true), true), ActChamber::LegislativeAssembly);
    $this->items = fn () => Hansard::where('major', ActChamber::LegislativeAssembly->major())->orderBy('hdate')->orderBy('hpos')->get();
    $this->memberId = StateMembers::memberId(State::AustralianCapitalTerritory, 9, ActChamber::LegislativeAssembly);
    (new StateMembers(State::AustralianCapitalTerritory))->save(new StateStint($this->memberId, 9, ActChamber::LegislativeAssembly, 'Ms', 'Sam', 'Sample', 'Examplebrook', 'Sample Party', '2024-10-19', 'general_election', null, 'still_in_office'));
});

afterEach(function () {
    File::deleteDirectory($this->directory);
});

describe('PdfDayLoader::load()', function () {
    describe('with a day not loaded before', function () {
        beforeEach(function () {
            act_loader_save_day($this->directory, act_loader_day());
            $this->result = $this->loader->load($this->directory);
        });

        it('writes each heading, speech and division', function () {
            expect($this->result['items'])->toBe(7);
        });

        it('heads the opening "Commencement"', function () {
            expect(($this->items)()->first()->epobject->body)->toBe('Commencement');
        });

        it('heads each topic', function () {
            expect(($this->items)()->where('htype', HansardType::MinorHeading->value)->pluck('epobject.body')->all())->toBe(['Example roads']);
        });

        it('numbers gids under the ACT\'s prefix by major heading', function () {
            expect(($this->items)()->pluck('gid')->last())->toBe('uk.org.publicwhip/actla/2026-12-03.2.5');
        });

        it('gives a matched speaker their member', function () {
            expect(($this->items)()->firstWhere('gid', 'uk.org.publicwhip/actla/2026-12-03.2.3')->speaker_id)->toBe($this->memberId);
        });

        it('escapes what was said', function () {
            expect(($this->items)()->firstWhere('gid', 'uk.org.publicwhip/actla/2026-12-03.2.3')->epobject->body)->toBe('<p>Will the minister act &amp; soon?</p>');
        });

        it('prints an unmatched speaker\'s name', function () {
            expect(($this->items)()->firstWhere('gid', 'uk.org.publicwhip/actla/2026-12-03.2.4')->epobject->body)->toBe('<p class="unknownspeaker">MR VISITOR:</p> <p>Yes.</p>');
        });

        it('lists a division\'s ayes and noes', function () {
            expect(($this->items)()->last()->epobject->body)->toBe('<p>Ayes 2: Ms Sample, Mr Visitor</p><p>Noes 0</p>');
        });

        it('reports no one missing from the files', function () {
            expect($this->result['unlisted'])->toBe([]);
        });

        it('links each item to the day\'s PDF', function () {
            expect(($this->items)()->first()->source_url)->toBe('https://example.org/sample-day.pdf');
        });

        it('marks a final day as not a proof', function () {
            expect(($this->items)()->contains('proof', true))->toBeFalse();
        });
    });

    describe('with a proof', function () {
        beforeEach(function () {
            act_loader_save_day($this->directory, act_loader_day(draft: 'true'), true);
            $this->loader->load($this->directory);
        });

        it('marks the day as a proof', function () {
            expect(($this->items)()->every('proof', true))->toBeTrue();
        });
    });

    describe('when the final day replaces a longer proof', function () {
        beforeEach(function () {
            act_loader_save_day($this->directory, act_loader_day(extra: '<procedural><p>The Assembly adjourned.</p></procedural>', draft: 'true'), true);
            $this->loader->load($this->directory);
            act_loader_save_day($this->directory, act_loader_day());
            $this->result = $this->loader->load($this->directory);
        });

        it('removes what the final day no longer has', function () {
            expect($this->result['removed'])->toBe(1);
        });
    });
});

describe('hansard:load-act', function () {
    beforeEach(function () {
        act_loader_save_day($this->directory . '/act_legislative_assembly_debates/' . ACT_LOADER_DATE, act_loader_day());
        act_loader_save_day($this->directory . '/act_legislative_assembly_debates/2026-12-01', act_loader_day('2026-12-01'), date: '2026-12-01');
        File::ensureDirectoryExists($this->directory . '/vic_legislative_assembly_debates/2026-09-24');
        File::put($this->directory . '/vic_legislative_assembly_debates/2026-09-24/event.json', json_encode(['title' => '24 September 2026', 'house' => 10]));
        $this->exit = Artisan::call('hansard:load-act', ['paths' => [$this->directory], '--from' => '2026-12-02']);
    });

    it('loads only the days in range', function () {
        expect(($this->items)()->map(fn (Hansard $item): string => $item->hdate->format('Y-m-d'))->unique()->values()->all())->toBe([ACT_LOADER_DATE]);
    });

    it('leaves other states\' days alone', function () {
        expect($this->exit)->toBe(0);
    });
});

it('rejects invalid replacement days', function (string $date, string $xml) {
    act_loader_save_day($this->directory, act_loader_day());
    $this->loader->load($this->directory);
    $before = ($this->items)()->pluck('gid')->all();
    act_loader_save_day($this->directory, $xml, date: $date);
    $exit = Artisan::call('hansard:load-act', ['paths' => [$this->directory]]);
    expect([$exit, ($this->items)()->pluck('gid')->all()])->toBe([1, $before]);
})->with([
    ['2026-02-30', act_loader_day('2026-02-30')],
    [ACT_LOADER_DATE, act_loader_day('2026-12-04')],
    [ACT_LOADER_DATE, '<day date="2026-12-03" draft="false"/>'],
    [ACT_LOADER_DATE, '<day date="2026-12-03" draft="false"><major>Business</major></day>'],
    [ACT_LOADER_DATE, act_loader_day(extra: '<unknown/>')],
]);

describe('when a shorter proof arrives', function () {
    beforeEach(function () {
        act_loader_save_day($this->directory, act_loader_day(extra: '<procedural><p>Published correction.</p></procedural>'));
        $this->loader->load($this->directory);
        act_loader_save_day($this->directory, act_loader_day(draft: 'true'), true);
        $this->exit = Artisan::call('hansard:load-act', ['paths' => [$this->directory]]);
    });

    it('rejects the proof', function () {
        expect($this->exit)->toBe(1);
    });

    it('keeps the final status', function () {
        expect(($this->items)()->contains('proof', true))->toBeFalse();
    });

    it('retains the published correction', function () {
        expect(($this->items)()->last()->epobject->body)->toBe('<p>Published correction.</p>');
    });
});

describe('after an interrupted swap', function () {
    beforeEach(function () {
        act_loader_save_day($this->directory . '/' . ACT_LOADER_DATE, act_loader_day());
        foreach (['.tmp', '.old'] as $suffix) {
            act_loader_save_day($this->directory . '/' . ACT_LOADER_DATE . $suffix, '<broken/>');
        }
        $this->exit = Artisan::call('hansard:load-act', ['paths' => [$this->directory]]);
    });

    it('skips staging and backup folders', function () {
        expect($this->exit)->toBe(0);
    });

    it('loads the complete day', function () {
        expect(($this->items)())->toHaveCount(7);
    });
});

it('rejects ambiguous proof status', function (array $event, string $draft) {
    act_loader_save_day($this->directory, act_loader_day(draft: $draft));
    File::put($this->directory . '/event.json', json_encode(['date' => ACT_LOADER_DATE] + $event));
    $exit = Artisan::call('hansard:load-act', ['paths' => [$this->directory]]);
    expect([$exit, ($this->items)()->count()])->toBe([1, 0]);
})->with([
    'missing flag' => [[], 'false'],
    'string flag' => [['draft' => 'false'], 'false'],
    'mismatched files' => [['draft' => false], 'true'],
]);
