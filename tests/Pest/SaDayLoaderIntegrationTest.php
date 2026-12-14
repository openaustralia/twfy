<?php

/**
 * @file
 * Loading a saved South Australian sitting day into the database. The day is made up, with fictional people.
 */

require_once __DIR__ . '/../bootstrap.php';

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use OpenAustralia\TWFY\Enums\HansardType;
use OpenAustralia\TWFY\Enums\State;
use OpenAustralia\TWFY\Models\Hansard;
use OpenAustralia\TWFY\Models\Member;
use OpenAustralia\TWFY\SaImport\SaChamber;
use OpenAustralia\TWFY\SaImport\SaDayLoader;
use OpenAustralia\TWFY\States\StateMembers;
use OpenAustralia\TWFY\States\StateStint;
use OpenAustralia\TWFY\XmlImport\HansardRowWriter;
use OpenAustralia\TWFY\XmlImport\Messages;

uses(TransactionalTestCase::class);

const SA_LOADER_DATE = '2026-11-26';

/**
 * A fictional subject: a talker's speech, and The Speaker.
 */
function sa_loader_subject(string $proceeding, string $subject, string $stage = 'published'): string {
    return <<<XML
      <hansard schemaVersion="4.0"><reviewStage>$stage</reviewStage>
        <proceeding><name>$proceeding</name>
          <subject><name>$subject</name>
            <talker role="member" id="9001" kind="speech">
              <name>Ms PLACEHOLDER</name><electorate id="e1">Exampleton</electorate>
              <startTime time="2026-11-26T14:03:08+10:30" />
              <text id="a"><by role="member" id="9001">Ms PLACEHOLDER (Exampleton) (14:03):</by> I move the motion.</text>
            </talker>
            <talker kind="speech" role="office"><name>The Speaker</name><text id="b">Order!</text></talker>
          </subject>
        </proceeding>
      </hansard>
      XML;
}

/**
 * Saves a day like fetch-sa.rb does.
 *
 * @param string $directory
 *   Where to save it.
 * @param array<int, string> $subjects
 *   Each subject's index and XML.
 * @param list<int> $listed
 *   The indices the table of contents lists, if not every subject's.
 */
function sa_loader_save_day(string $directory, array $subjects, ?array $listed = null): void {
    File::ensureDirectoryExists($directory . '/subjects');
    File::put($directory . '/event.json', json_encode([
        'houseCode' => 'lh',
        'date' => SA_LOADER_DATE,
        'pdfUrl' => 'https://hansardsearch.parliament.sa.gov.au/api/hansard/lh/2026-11-26/pdf',
        'subjectCount' => 99,
    ]));
    $entries = array_map(fn (int $index): array => ['type' => 'subject', 'names' => ["Topic $index"], 'index' => $index], $listed ?? array_keys($subjects));
    File::put($directory . '/toc.json', json_encode(['date' => SA_LOADER_DATE, 'proceedings' => [['name' => 'Business', 'subjects' => $entries]]]));
    foreach ($subjects as $index => $xml) {
        File::put("$directory/subjects/$index.xml", $xml);
    }
}

beforeEach(function () {
    $this->directory = sys_get_temp_dir() . '/sa-loader-spec-' . uniqid();
    $this->loader = new SaDayLoader(new HansardRowWriter(new Messages(true), true));
    $this->items = fn () => Hansard::onDay(SaChamber::HouseOfAssembly->major(), SA_LOADER_DATE)->orderBy('hpos')->get();
    $this->subjects = [
        1 => sa_loader_subject('Question Time', 'Example Roads'),
        2 => sa_loader_subject('Question Time', 'Example Rail'),
    ];
});

afterEach(function () {
    File::deleteDirectory($this->directory);
});

describe('SaDayLoader::load()', function () {
    describe('with a day not loaded before', function () {
        beforeEach(function () {
            sa_loader_save_day($this->directory, $this->subjects);
            $this->result = $this->loader->load($this->directory);
        });

        it('writes each heading and speech', function () {
            expect($this->result['items'])->toBe(7);
        });

        it('gives each subject its own topic in the gids', function () {
            expect(($this->items)()->pluck('gid')->last())->toBe('uk.org.publicwhip/saha/2026-11-26.2.3');
        });

        it('heads the day with the proceeding once', function () {
            expect(($this->items)()->where('htype', HansardType::MajorHeading->value)->count())->toBe(1);
        });

        it('heads each subject', function () {
            expect(($this->items)()->where('htype', HansardType::MinorHeading->value)->pluck('epobject.body')->all())->toBe(['Example Roads', 'Example Rail']);
        });

        it('makes a member row for a new speaker', function () {
            expect(Member::find(5090011)?->only(['house', 'person_id', 'title', 'last_name', 'constituency']))
              ->toBe(['house' => 7, 'person_id' => 5009001, 'title' => 'Ms', 'last_name' => 'Placeholder', 'constituency' => 'Exampleton']);
        });

        it('reports the speaker missing from the files', function () {
            expect($this->result['unlisted'])->toBe([9001 => 'Ms PLACEHOLDER']);
        });

        it('gives the speech its time', function () {
            expect(($this->items)()->firstWhere('gid', 'uk.org.publicwhip/saha/2026-11-26.1.3')->htime)->toBe('14:03:08');
        });

        it('shows an office as printed', function () {
            expect(($this->items)()->firstWhere('gid', 'uk.org.publicwhip/saha/2026-11-26.1.4')->epobject->body)->toBe('<p class="unknownspeaker">The Speaker:</p> <p>Order!</p>');
        });

        it('links each item to the day\'s PDF', function () {
            expect(($this->items)()->first()->source_url)->toBe('https://hansardsearch.parliament.sa.gov.au/api/hansard/lh/2026-11-26/pdf');
        });

        it('marks a published day as not a proof', function () {
            expect(($this->items)()->contains('proof', true))->toBeFalse();
        });
    });

    describe('with the speaker in the members files', function () {
        beforeEach(function () {
            (new StateMembers(State::SouthAustralia))->save(new StateStint(5090011, 9001, SaChamber::HouseOfAssembly, 'Ms', 'Pat', 'Placeholder', 'Exampleton', 'Sample Party', '2022-03-19', 'general_election', null, 'still_in_office'));
            sa_loader_save_day($this->directory, $this->subjects);
            $this->result = $this->loader->load($this->directory);
        });

        it('reports no one missing', function () {
            expect($this->result['unlisted'])->toBe([]);
        });

        it('keeps their name from the files', function () {
            expect(Member::find(5090011)->first_name)->toBe('Pat');
        });
    });

    describe('with a subject not published yet', function () {
        beforeEach(function () {
            sa_loader_save_day($this->directory, [1 => $this->subjects[1], 2 => sa_loader_subject('Question Time', 'Example Rail', 'proof')]);
            $this->loader->load($this->directory);
        });

        it('marks the day as a proof', function () {
            expect(($this->items)()->every('proof', true))->toBeTrue();
        });
    });

    describe('when a subject was not saved', function () {
        beforeEach(function () {
            sa_loader_save_day($this->directory, $this->subjects);
            $this->loader->load($this->directory);
            File::delete($this->directory . '/subjects/2.xml');
            $this->result = $this->loader->load($this->directory);
        });

        it('counts it as missing', function () {
            expect($this->result['missing'])->toBe(1);
        });

        it('keeps what an earlier load stored for it', function () {
            expect(($this->items)()->count())->toBe(7);
        });
    });

    describe('when a subject has gone since an earlier load', function () {
        beforeEach(function () {
            sa_loader_save_day($this->directory, $this->subjects);
            $this->loader->load($this->directory);
            File::delete($this->directory . '/subjects/2.xml');
            sa_loader_save_day($this->directory, [1 => $this->subjects[1]]);
            $this->result = $this->loader->load($this->directory);
        });

        it('removes its items', function () {
            expect($this->result['removed'])->toBe(3);
        });
    });
});

describe('hansard:load-sa', function () {
    beforeEach(function () {
        sa_loader_save_day($this->directory . '/sa_house_of_assembly_debates/' . SA_LOADER_DATE, $this->subjects);
        File::ensureDirectoryExists($this->directory . '/vic_legislative_assembly_debates/2026-09-24');
        File::put($this->directory . '/vic_legislative_assembly_debates/2026-09-24/event.json', json_encode(['title' => '24 September 2026', 'house' => 10]));
        $this->exit = Artisan::call('hansard:load-sa', ['paths' => [$this->directory]]);
    });

    it('loads the day', function () {
        expect(($this->items)()->count())->toBe(7);
    });

    it('says which day it is loading', function () {
        expect(Artisan::output())->toContain('Loading ' . SA_LOADER_DATE);
    });

    it('leaves other states\' days alone', function () {
        expect($this->exit)->toBe(0);
    });
});
