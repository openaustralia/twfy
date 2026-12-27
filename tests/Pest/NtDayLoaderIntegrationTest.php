<?php

/**
 * @file
 * Loading a saved Northern Territory sitting day into the database. The day is made up, with fictional people.
 */

require_once __DIR__ . '/../bootstrap.php';

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use OpenAustralia\TWFY\Enums\HansardType;
use OpenAustralia\TWFY\Enums\State;
use OpenAustralia\TWFY\Models\Hansard;
use OpenAustralia\TWFY\NtImport\NtChamber;
use OpenAustralia\TWFY\States\PdfDayLoader;
use OpenAustralia\TWFY\States\StateMembers;
use OpenAustralia\TWFY\States\StateStint;
use OpenAustralia\TWFY\XmlImport\HansardRowWriter;
use OpenAustralia\TWFY\XmlImport\Messages;

uses(TransactionalTestCase::class);

const NT_LOADER_DATE = '2026-11-24';

/**
 * A fictional day, as parse-nt.rb writes day.xml: the opening, a question with its answer, an interjection by someone
 * not matched, and a division.
 */
function nt_loader_day(string $extra = '', string $draft = 'false'): string {
    return <<<XML
      <?xml version="1.0" encoding="UTF-8"?>
      <day date="2026-11-24" draft="$draft">
        <procedural><p>Madam Speaker Example took the Chair at 10 am.</p></procedural>
        <major>QUESTION TIME</major>
        <minor>Example Roads</minor>
        <speech kind="question" label="Ms SAMPLE to MINISTER for ROADS" name="Ms SAMPLE" to="MINISTER for ROADS" ntid="9"><p>Will the minister act &amp; soon?</p></speech>
        <speech kind="answer" label="ANSWER" portfolio="MINISTER for ROADS"><p>Yes.</p></speech>
        <speech kind="interjection" label="Mr Visitor:" name="Mr VISITOR"><p>Hear, hear!</p></speech>
        <division><ayes><member ntid="9">Ms SAMPLE</member><member>Mr VISITOR</member></ayes><noes/></division>
        $extra
      </day>
      XML;
}

/**
 * Saves a day like parse-nt.rb does.
 */
function nt_loader_save_day(string $directory, string $xml, bool $draft = false): void {
    File::ensureDirectoryExists($directory);
    File::put($directory . '/event.json', json_encode([
        'date' => NT_LOADER_DATE,
        'draft' => $draft,
        'pdf' => 'https://example.org/sample-day.pdf',
    ]));
    File::put($directory . '/day.xml', $xml);
}

beforeEach(function () {
    $this->directory = sys_get_temp_dir() . '/nt-loader-spec-' . uniqid();
    $this->loader = new PdfDayLoader(new HansardRowWriter(new Messages(true), true), NtChamber::LegislativeAssembly);
    $this->items = fn () => Hansard::onDay(NtChamber::LegislativeAssembly->major(), NT_LOADER_DATE)->orderBy('hpos')->get();
    $this->memberId = StateMembers::memberId(State::NorthernTerritory, 9, NtChamber::LegislativeAssembly);
    (new StateMembers(State::NorthernTerritory))->save(new StateStint($this->memberId, 9, NtChamber::LegislativeAssembly, '', 'Sam', 'Sample', 'Northpoint', 'Sample Party', '2024-08-24', 'general_election', null, 'still_in_office'));
});

afterEach(function () {
    File::deleteDirectory($this->directory);
});

describe('PdfDayLoader::load()', function () {
    describe('with a day not loaded before', function () {
        beforeEach(function () {
            nt_loader_save_day($this->directory, nt_loader_day());
            $this->result = $this->loader->load($this->directory);
        });

        it('writes each heading, speech and division', function () {
            expect($this->result['items'])->toBe(8);
        });

        it('heads the opening "Commencement"', function () {
            expect(($this->items)()->first()->epobject->body)->toBe('Commencement');
        });

        it('heads each topic', function () {
            expect(($this->items)()->where('htype', HansardType::MinorHeading->value)->pluck('epobject.body')->all())->toBe(['Example Roads']);
        });

        it('numbers gids by major heading', function () {
            expect(($this->items)()->pluck('gid')->last())->toBe('uk.org.publicwhip/ntla/2026-11-24.2.6');
        });

        it('gives a matched speaker their member', function () {
            expect(($this->items)()->firstWhere('gid', 'uk.org.publicwhip/ntla/2026-11-24.2.3')->speaker_id)->toBe($this->memberId);
        });

        it('escapes what was said', function () {
            expect(($this->items)()->firstWhere('gid', 'uk.org.publicwhip/ntla/2026-11-24.2.3')->epobject->body)->toBe('<p>Will the minister act &amp; soon?</p>');
        });

        it('labels an answer with its portfolio', function () {
            expect(($this->items)()->firstWhere('gid', 'uk.org.publicwhip/ntla/2026-11-24.2.4')->epobject->body)->toBe('<p class="unknownspeaker">Answer (MINISTER for ROADS):</p> <p>Yes.</p>');
        });

        it('prints an unmatched speaker\'s name', function () {
            expect(($this->items)()->firstWhere('gid', 'uk.org.publicwhip/ntla/2026-11-24.2.5')->epobject->body)->toBe('<p class="unknownspeaker">Mr VISITOR:</p> <p>Hear, hear!</p>');
        });

        it('lists a division\'s ayes and noes', function () {
            expect(($this->items)()->last()->epobject->body)->toBe('<p>Ayes 2: Ms SAMPLE, Mr VISITOR</p><p>Noes 0</p>');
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

    describe('with a draft', function () {
        beforeEach(function () {
            nt_loader_save_day($this->directory, nt_loader_day(draft: 'true'), true);
            $this->loader->load($this->directory);
        });

        it('marks the day as a proof', function () {
            expect(($this->items)()->every('proof', true))->toBeTrue();
        });
    });

    describe('when the final day replaces a longer draft', function () {
        beforeEach(function () {
            nt_loader_save_day($this->directory, nt_loader_day('<procedural><p>The Assembly adjourned.</p></procedural>', draft: 'true'), true);
            $this->loader->load($this->directory);
            nt_loader_save_day($this->directory, nt_loader_day());
            $this->result = $this->loader->load($this->directory);
        });

        it('removes what the final day no longer has', function () {
            expect($this->result['removed'])->toBe(1);
        });
    });
});

describe('hansard:load-nt', function () {
    beforeEach(function () {
        nt_loader_save_day($this->directory . '/nt_legislative_assembly_debates/' . NT_LOADER_DATE, nt_loader_day());
        File::ensureDirectoryExists($this->directory . '/vic_legislative_assembly_debates/2026-09-24');
        File::put($this->directory . '/vic_legislative_assembly_debates/2026-09-24/event.json', json_encode(['title' => '24 September 2026', 'house' => 10]));
        $this->exit = Artisan::call('hansard:load-nt', ['paths' => [$this->directory]]);
    });

    it('loads the day', function () {
        expect(($this->items)()->count())->toBe(8);
    });

    it('leaves other states\' days alone', function () {
        expect($this->exit)->toBe(0);
    });
});
