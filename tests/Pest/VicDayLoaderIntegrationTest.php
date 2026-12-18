<?php

/**
 * @file
 * Loading a saved Victorian sitting day into the database. The day is made up, with fictional people.
 */

require_once __DIR__ . '/../bootstrap.php';

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use OpenAustralia\TWFY\Enums\HansardType;
use OpenAustralia\TWFY\Enums\State;
use OpenAustralia\TWFY\Models\Hansard;
use OpenAustralia\TWFY\Models\Member;
use OpenAustralia\TWFY\States\StateMembers;
use OpenAustralia\TWFY\States\StateStint;
use OpenAustralia\TWFY\VicImport\VicChamber;
use OpenAustralia\TWFY\VicImport\VicDayLoader;
use OpenAustralia\TWFY\XmlImport\HansardRowWriter;
use OpenAustralia\TWFY\XmlImport\Messages;

uses(TransactionalTestCase::class);

const VIC_LOADER_DATE = '2026-09-24';

/**
 * A fictional page: a table of contents listing the day's two pages, and some Hansard.
 */
function vic_loader_page(string $hansard, string $proof = 'false'): string {
    $details = '/parliamentary-activity/hansard/hansard-details/';
    return '<!DOCTYPE html><html><head><meta charset="utf-8"></head><body><main>'
      . '<div id="page-start" data-is-proof="' . $proof . '"></div><table-of-contents><ul>'
      . '<li><details><summary><h5>Questions without notice</h5></summary><ul>'
      . '<li><a href="' . $details . 'HANSARD-1-10">Example roads</a></li>'
      . '<li><a href="' . $details . 'HANSARD-1-11">Example rail</a></li></ul></details></li>'
      . '</ul></table-of-contents><div class="HpsHansard">' . $hansard . '</div></main></body></html>';
}

/**
 * A speech by a numbered member.
 */
function vic_loader_speech(int $id, string $name, string $text): string {
    return '<div data-js-hook="speech-wrapper" id="' . $id . '"><p><span class="HpsNormal"><span class="HpsBy">'
      . '<a href="/members/' . $id . '" data-speaker-name="' . $name . '">' . $name . ' (Exampleton) (14:03):</a></span> '
      . $text . '</span></p></div>';
}

/**
 * Saves a day like fetch-vic.rb does.
 *
 * @param string $directory
 *   Where to save it.
 * @param array<string, string> $pages
 *   Each page's id and HTML.
 */
function vic_loader_save_day(string $directory, array $pages, string $status = 'Final'): void {
    File::ensureDirectoryExists($directory . '/pages');
    File::put($directory . '/event.json', json_encode([
        'id' => 'HANSARD-1-99',
        'title' => '24 September 2026',
        'house' => 10,
        'status' => $status,
        'downloadButton' => ['href' => '/4aa1a3/globalassets/day.pdf'],
        'onlineButton' => ['href' => '/parliamentary-activity/hansard/hansard-details/HANSARD-1-10'],
    ]));
    foreach ($pages as $id => $html) {
        File::put("$directory/pages/$id.html.gz", gzencode($html));
    }
}

beforeEach(function () {
    $this->directory = sys_get_temp_dir() . '/vic-loader-spec-' . uniqid();
    $this->loader = new VicDayLoader(new HansardRowWriter(new Messages(true), true));
    $this->items = fn () => Hansard::onDay(VicChamber::LegislativeAssembly->major(), VIC_LOADER_DATE)->orderBy('hpos')->get();
    $this->first = vic_loader_page('<p><span class="HpsProceedingHeading">Questions without notice</span></p>'
      . '<p><span class="HpsSubjectHeading">Example roads</span></p>'
      . vic_loader_speech(9001, 'Pat PLACEHOLDER', 'My question is to the minister.')
      . '<div data-js-hook="speech-wrapper" id="69"><p><span class="HpsNormal"><span class="HpsBy"><a href="/members/69">The SPEAKER:</a></span> Order!</span></p></div>');
    $this->second = vic_loader_page('<p><span class="HpsSubjectHeading">Example rail</span></p>'
      . '<p><span class="HpsBold">Pat PLACEHOLDER</span> (Exampleton) (14:10): I move:</p>');
});

afterEach(function () {
    File::deleteDirectory($this->directory);
});

describe('VicDayLoader::load()', function () {
    describe('with a day not loaded before', function () {
        beforeEach(function () {
            vic_loader_save_day($this->directory, ['HANSARD-1-10' => $this->first, 'HANSARD-1-11' => $this->second]);
            $this->result = $this->loader->load($this->directory);
        });

        it('writes each heading and speech', function () {
            expect($this->result['items'])->toBe(6);
        });

        it('gives each page its own topic gids', function () {
            expect(($this->items)()->pluck('gid')->last())->toBe('uk.org.publicwhip/vicla/2026-09-24.2.2');
        });

        it('heads the day with the proceeding once', function () {
            expect(($this->items)()->where('htype', HansardType::MajorHeading->value)->count())->toBe(1);
        });

        it('makes a member row for a new speaker', function () {
            expect(Member::find(4090011)?->only(['house', 'person_id', 'first_name', 'last_name', 'constituency']))
              ->toBe(['house' => 5, 'person_id' => 4009001, 'first_name' => 'Pat', 'last_name' => 'Placeholder', 'constituency' => 'Exampleton']);
        });

        it('reports a speaker not in the files', function () {
            expect($this->result['unlisted'])->toBe([9001 => 'Pat PLACEHOLDER', 69 => 'The SPEAKER']);
        });

        it('makes no row for an office with no name', function () {
            expect(Member::whereBetween('member_id', StateMembers::memberIdRange(State::Victoria, 69))->exists())->toBeFalse();
        });

        it('shows the office as printed', function () {
            expect(($this->items)()->firstWhere('gid', 'uk.org.publicwhip/vicla/2026-09-24.1.4')->epobject->body)->toBe('<p class="unknownspeaker">The SPEAKER:</p> <p>Order!</p>');
        });

        it('finds an unnumbered speaker by name', function () {
            expect(($this->items)()->last()->speaker_id)->toBe(4090011);
        });

        it('links each item to the day\'s PDF', function () {
            expect(($this->items)()->first()->source_url)->toBe('https://www.parliament.vic.gov.au/4aa1a3/globalassets/day.pdf');
        });

        it('marks a final day as not a proof', function () {
            expect(($this->items)()->contains('proof', true))->toBeFalse();
        });
    });

    describe('with the Speaker in the members files', function () {
        beforeEach(function () {
            (new StateMembers(State::Victoria))->save(new StateStint(4000691, 69, VicChamber::LegislativeAssembly, 'Ms', 'Sam', 'Specimen', 'Testville', 'Sample Party', '2022-11-26', 'general_election', null, 'still_in_office'));
            vic_loader_save_day($this->directory, ['HANSARD-1-10' => $this->first, 'HANSARD-1-11' => $this->second]);
            $this->loader->load($this->directory);
        });

        it('gives the Speaker\'s rulings to them', function () {
            expect(($this->items)()->firstWhere('gid', 'uk.org.publicwhip/vicla/2026-09-24.1.4')->speaker_id)->toBe(4000691);
        });
    });

    describe('with a proof', function () {
        beforeEach(function () {
            vic_loader_save_day($this->directory, ['HANSARD-1-10' => $this->first, 'HANSARD-1-11' => $this->second], 'Proof');
            $this->loader->load($this->directory);
        });

        it('marks the items as a proof', function () {
            expect(($this->items)()->every('proof', true))->toBeTrue();
        });
    });

    describe('when a page was not saved', function () {
        beforeEach(function () {
            vic_loader_save_day($this->directory, ['HANSARD-1-10' => $this->first, 'HANSARD-1-11' => $this->second]);
            $this->loader->load($this->directory);
            File::delete($this->directory . '/pages/HANSARD-1-11.html.gz');
            $this->result = $this->loader->load($this->directory);
        });

        it('counts it as missing', function () {
            expect($this->result['missing'])->toBe(1);
        });

        it('keeps what an earlier load stored', function () {
            expect(($this->items)()->count())->toBe(6);
        });
    });

    describe('when a page has gone since a load', function () {
        beforeEach(function () {
            vic_loader_save_day($this->directory, ['HANSARD-1-10' => $this->first, 'HANSARD-1-11' => $this->second]);
            $this->loader->load($this->directory);
            $only = str_replace('<li><a href="/parliamentary-activity/hansard/hansard-details/HANSARD-1-11">Example rail</a></li>', '', $this->first);
            vic_loader_save_day($this->directory, ['HANSARD-1-10' => $only]);
            File::delete($this->directory . '/pages/HANSARD-1-11.html.gz');
            $this->result = $this->loader->load($this->directory);
        });

        it('removes its items', function () {
            expect($this->result['removed'])->toBe(2);
        });
    });
});

describe('hansard:load-vic', function () {
    beforeEach(function () {
        vic_loader_save_day($this->directory . '/vic_legislative_assembly_debates/' . VIC_LOADER_DATE, ['HANSARD-1-10' => $this->first, 'HANSARD-1-11' => $this->second]);
        File::ensureDirectoryExists($this->directory . '/nsw_legislative_assembly_debates/2026-03-05');
        File::put($this->directory . '/nsw_legislative_assembly_debates/2026-03-05/event.json', json_encode(['date' => '2026-03-05', 'Chamber' => 'Legislative Assembly']));
        File::ensureDirectoryExists($this->directory . '/sa_house_of_assembly_debates/2026-11-26');
        File::put($this->directory . '/sa_house_of_assembly_debates/2026-11-26/event.json', json_encode(['date' => '2026-11-26', 'houseCode' => 'lh']));
        $this->exit = Artisan::call('hansard:load-vic', ['paths' => [$this->directory]]);
    });

    it('loads the day', function () {
        expect(($this->items)()->count())->toBe(6);
    });

    it('says which day it is loading', function () {
        expect(Artisan::output())->toContain('Loading ' . VIC_LOADER_DATE);
    });

    it('leaves other states\' days alone', function () {
        expect($this->exit)->toBe(0);
    });
});
