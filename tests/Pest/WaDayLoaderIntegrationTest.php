<?php

/**
 * @file
 * Loading a saved Western Australian sitting day into the database. The day is made up, with fictional people.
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
use OpenAustralia\TWFY\WaImport\WaChamber;
use OpenAustralia\TWFY\WaImport\WaDayLoader;
use OpenAustralia\TWFY\XmlImport\HansardRowWriter;
use OpenAustralia\TWFY\XmlImport\Messages;

uses(TransactionalTestCase::class);

const WA_LOADER_DATE = '2026-11-26';

/**
 * A fictional talker. A member's referenceid is their register number, or the Hansard system's own id when the
 * Hansard has no number for them.
 */
function wa_loader_talker(string $name, string $referenceId, string $words, string $role = 'member'): string {
    return <<<XML
      <talker role="$role" id="0f0f0f0f0f0f0f0f0f0f0f0f0f0f0f0f" referenceid="$referenceId" kind="speech">
        <name>$name</name><electorate id="e1">Exampleton</electorate>
        <startTime time="2026-11-26T14:03:08+08:00" />
        <text id="t"><by role="$role" referenceid="$referenceId">$name (2.03 pm):</by> $words</text>
      </talker>
      XML;
}

/**
 * A fictional day: two subjects under one proceeding, each a member's speech and the Speaker.
 *
 * @param list<string> $subjects
 *   Each subject's name.
 */
function wa_loader_day(array $subjects, string $speaker, string $stage = 'published'): string {
    $body = '';
    foreach ($subjects as $subject) {
        $body .= "<subject><name>$subject</name>" . $speaker . wa_loader_talker('The SPEAKER', '', 'Order!', 'office') . '</subject>';
    }
    return <<<XML
      <hansard schemaVersion="4.0">
        <header><date date="2026-11-26T13:00:00+08:00" /><house>Legislative Assembly</house><reviewStage>$stage</reviewStage></header>
        <proceeding><name>Questions without notice</name><text id="h"><heading>Questions without notice</heading></text>$body</proceeding>
      </hansard>
      XML;
}

/**
 * Saves a day like fetch-wa.rb does.
 */
function wa_loader_save_day(string $directory, string $xml): void {
    File::ensureDirectoryExists($directory);
    File::put($directory . '/event.json', json_encode(['sittingDate' => WA_LOADER_DATE, 'houseCode' => 'lh', 'houseName' => 'Legislative Assembly', 'hasPdf' => true, 'hasXml' => true]));
    File::put($directory . '/day.xml', $xml);
}

/**
 * Puts a member in the members files, sitting in a chamber on the day.
 */
function wa_loader_member(int $stateId, WaChamber $chamber, string $first, string $last, string $electorate = 'Exampleton'): void {
    (new StateMembers(State::WesternAustralia))->save(new StateStint(StateMembers::memberId(State::WesternAustralia, $stateId, $chamber), $stateId, $chamber, 'Mr', $first, $last, $electorate, 'Sample Party', '2025-03-08', 'general_election', null, 'still_in_office'));
}

beforeEach(function () {
    $this->directory = sys_get_temp_dir() . '/wa-loader-spec-' . uniqid();
    $this->loader = new WaDayLoader(new HansardRowWriter(new Messages(true), true));
    $this->items = fn () => Hansard::onDay(WaChamber::LegislativeAssembly->major(), WA_LOADER_DATE)->orderBy('hpos')->get();
    $this->numbered = wa_loader_talker('Mr Sam Placeholder', '9010', 'I move the motion.');
    $this->unnumbered = wa_loader_talker('Mr Alex Example', 'a1b2c3d4e5f6a1b2c3d4e5f6a1b2c3d4', 'I second it.');
    $this->speech = fn () => ($this->items)()->firstWhere('gid', 'uk.org.publicwhip/wala/2026-11-26.1.3');
});

afterEach(function () {
    File::deleteDirectory($this->directory);
});

describe('WaDayLoader::load()', function () {
    describe('with a day not loaded before', function () {
        beforeEach(function () {
            wa_loader_save_day($this->directory, wa_loader_day(['Example Roads', 'Example Rail'], $this->numbered));
            $this->result = $this->loader->load($this->directory);
        });

        it('writes each heading and speech', function () {
            expect($this->result['items'])->toBe(7);
        });

        it('gives each subject its own topic in the gids', function () {
            expect(($this->items)()->pluck('gid')->last())->toBe('uk.org.publicwhip/wala/2026-11-26.2.3');
        });

        it('heads the day with the proceeding once', function () {
            expect(($this->items)()->where('htype', HansardType::MajorHeading->value)->count())->toBe(1);
        });

        it('heads each subject', function () {
            expect(($this->items)()->where('htype', HansardType::MinorHeading->value)->pluck('epobject.body')->all())->toBe(['Example Roads', 'Example Rail']);
        });

        it('makes no member row from the Hansard', function () {
            expect(Member::where('member_id', '>=', 8000000)->count())->toBe(0);
        });

        it('reports the numbered speaker missing from the files, once', function () {
            expect($this->result['unmatched'])->toBe(['Mr Sam Placeholder (9010)']);
        });

        it('shows the numbered speaker as printed', function () {
            expect(($this->speech)()->epobject->body)->toBe('<p class="unknownspeaker">Mr Sam Placeholder:</p> <p>I move the motion.</p>');
        });

        it('gives the speech its time', function () {
            expect(($this->speech)()->htime)->toBe('14:03:08');
        });

        it('shows an office as printed', function () {
            expect(($this->items)()->firstWhere('gid', 'uk.org.publicwhip/wala/2026-11-26.1.4')->epobject->body)->toBe('<p class="unknownspeaker">The SPEAKER:</p> <p>Order!</p>');
        });

        it('links each item to the day on the Parliament\'s site', function () {
            expect(($this->items)()->first()->source_url)->toBe('https://www.parliament.wa.gov.au/hansard/daily/lh/2026-11-26');
        });

        it('marks a published day as not a proof', function () {
            expect(($this->items)()->contains('proof', true))->toBeFalse();
        });
    });

    describe('with the numbered speaker in the members files', function () {
        beforeEach(function () {
            wa_loader_member(9010, WaChamber::LegislativeAssembly, 'Sam', 'Placeholder');
            wa_loader_save_day($this->directory, wa_loader_day(['Example Roads'], $this->numbered));
            $this->result = $this->loader->load($this->directory);
        });

        it('reports no one missing', function () {
            expect($this->result['unmatched'])->toBe([]);
        });

        it('gives the speech to their row', function () {
            expect(($this->speech)()->speaker_id)->toBe(8009011);
        });
    });

    describe('with the speaker\'s number belonging to someone else in the files', function () {
        beforeEach(function () {
            wa_loader_member(9010, WaChamber::LegislativeAssembly, 'Jo', 'Otherperson');
            wa_loader_save_day($this->directory, wa_loader_day(['Example Roads'], $this->numbered));
            $this->result = $this->loader->load($this->directory);
        });

        it('gives the speech to no one', function () {
            expect(($this->speech)()->speaker_id)->toBe(0);
        });

        it('reports the speaker', function () {
            expect($this->result['unmatched'])->toBe(['Mr Sam Placeholder (9010)']);
        });
    });

    describe('with the speaker\'s number unknown but their name printed in capitals', function () {
        beforeEach(function () {
            wa_loader_member(9020, WaChamber::LegislativeAssembly, 'Alex', 'Example');
            wa_loader_save_day($this->directory, wa_loader_day(['Example Roads'], wa_loader_talker('MR ALEX EXAMPLE', '100990', 'I second it.')));
            $this->result = $this->loader->load($this->directory);
        });

        it('matches them by name', function () {
            expect(($this->speech)()->speaker_id)->toBe(8009021);
        });
    });

    describe('with a speaker printed by the initials of their given names, asking a question', function () {
        beforeEach(function () {
            wa_loader_member(9020, WaChamber::LegislativeAssembly, 'Alex Robin', 'Example');
            wa_loader_save_day($this->directory, wa_loader_day(['Example Roads'], wa_loader_talker('Mr A.R. EXAMPLE to the Premier', '', 'What is the plan?')));
            $this->result = $this->loader->load($this->directory);
        });

        it('matches them', function () {
            expect(($this->speech)()->speaker_id)->toBe(8009021);
        });
    });

    describe('with a speaker printed by their first given name only, answering', function () {
        beforeEach(function () {
            wa_loader_member(9020, WaChamber::LegislativeAssembly, 'Alex Robin', 'Example');
            wa_loader_save_day($this->directory, wa_loader_day(['Example Roads'], wa_loader_talker('Hon Alex Example replied', '', 'Soon.')));
            $this->result = $this->loader->load($this->directory);
        });

        it('matches them', function () {
            expect(($this->speech)()->speaker_id)->toBe(8009021);
        });
    });

    describe('with a speaker whose given names the Hansard hyphenates and the files do not', function () {
        beforeEach(function () {
            wa_loader_member(9020, WaChamber::LegislativeAssembly, 'Alex Robin', 'Example');
            wa_loader_save_day($this->directory, wa_loader_day(['Example Roads'], wa_loader_talker('Ms Alex-Robin Example', '', 'Hear, hear.')));
            $this->result = $this->loader->load($this->directory);
        });

        it('matches them', function () {
            expect(($this->speech)()->speaker_id)->toBe(8009021);
        });
    });

    describe('with a division outside any subject', function () {
        beforeEach(function () {
            $day = str_replace('</proceeding>', '<text id="d"><item>Ayes (2)</item></text></proceeding>', wa_loader_day(['Example Roads'], $this->numbered));
            wa_loader_save_day($this->directory, $day);
            $this->loader->load($this->directory);
        });

        it('keeps it, after the subject, under the proceeding', function () {
            $last = ($this->items)()->last();
            expect([$last->epobject->body, $last->subsection_id])->toBe(['<p class="item">Ayes (2)</p>', ($this->items)()->first()->epobject_id]);
        });
    });

    describe('with a speaker the Hansard has no number for', function () {
        describe('and one member of the chamber sitting with their name', function () {
            beforeEach(function () {
                wa_loader_member(9020, WaChamber::LegislativeAssembly, 'Alex', 'Example');
                wa_loader_save_day($this->directory, wa_loader_day(['Example Roads'], $this->unnumbered));
                $this->result = $this->loader->load($this->directory);
            });

            it('gives the speech to that member', function () {
                expect(($this->speech)()->speaker_id)->toBe(8009021);
            });

            it('reports no one unmatched', function () {
                expect($this->result['unmatched'])->toBe([]);
            });
        });

        describe('and two members of the chamber sitting with their name', function () {
            beforeEach(function () {
                wa_loader_member(9020, WaChamber::LegislativeAssembly, 'Alex', 'Example');
                wa_loader_member(9030, WaChamber::LegislativeAssembly, 'Alex', 'Example', 'Sampleville');
                wa_loader_save_day($this->directory, wa_loader_day(['Example Roads'], $this->unnumbered));
                $this->result = $this->loader->load($this->directory);
            });

            it('gives the speech to neither', function () {
                expect(($this->speech)()->speaker_id)->toBe(0);
            });

            it('shows the name as printed', function () {
                expect(($this->speech)()->epobject->body)->toBe('<p class="unknownspeaker">Mr Alex Example:</p> <p>I second it.</p>');
            });

            it('reports the name as unmatched', function () {
                expect($this->result['unmatched'])->toBe(['Mr Alex Example']);
            });
        });

        describe('and a member with their name only in the other chamber', function () {
            beforeEach(function () {
                wa_loader_member(9020, WaChamber::LegislativeCouncil, 'Alex', 'Example');
                wa_loader_save_day($this->directory, wa_loader_day(['Example Roads'], $this->unnumbered));
                $this->result = $this->loader->load($this->directory);
            });

            it('gives the speech to no one', function () {
                expect(($this->speech)()->speaker_id)->toBe(0);
            });
        });
    });

    describe('with a day not published yet', function () {
        beforeEach(function () {
            wa_loader_save_day($this->directory, wa_loader_day(['Example Roads'], $this->numbered, 'draft'));
            $this->loader->load($this->directory);
        });

        it('marks the day as a proof', function () {
            expect(($this->items)()->every('proof', true))->toBeTrue();
        });
    });

    describe('when a subject has gone since an earlier load', function () {
        beforeEach(function () {
            wa_loader_save_day($this->directory, wa_loader_day(['Example Roads', 'Example Rail'], $this->numbered));
            $this->loader->load($this->directory);
            wa_loader_save_day($this->directory, wa_loader_day(['Example Roads'], $this->numbered));
            $this->result = $this->loader->load($this->directory);
        });

        it('removes its items', function () {
            expect($this->result['removed'])->toBe(3);
        });
    });
});

describe('hansard:load-wa', function () {
    beforeEach(function () {
        wa_loader_save_day($this->directory . '/wa_legislative_assembly_debates/' . WA_LOADER_DATE, wa_loader_day(['Example Roads', 'Example Rail'], $this->numbered));
        File::ensureDirectoryExists($this->directory . '/sa_house_of_assembly_debates/2026-11-26');
        File::put($this->directory . '/sa_house_of_assembly_debates/2026-11-26/event.json', json_encode(['houseCode' => 'lh', 'date' => '2026-11-26']));
        $this->exit = Artisan::call('hansard:load-wa', ['paths' => [$this->directory]]);
    });

    it('loads the day', function () {
        expect(($this->items)()->count())->toBe(7);
    });

    it('says which day it is loading', function () {
        expect(Artisan::output())->toContain('Loading ' . WA_LOADER_DATE);
    });

    it('leaves other states\' days alone', function () {
        expect($this->exit)->toBe(0);
    });
});

describe('WA historical updates', function () {
    it('keeps the published day when only headings arrive', function () {
        wa_loader_save_day($this->directory, wa_loader_day(['Roads'], $this->numbered));
        $this->loader->load($this->directory);
        $before = ($this->items)()->pluck('gid')->all();
        $xml = str_replace('</proceeding>', '<subject><name>Motion</name></subject></proceeding>', wa_loader_day([], ''));
        wa_loader_save_day($this->directory, $xml);
        expect(Artisan::call('hansard:load-wa', ['paths' => [$this->directory]]))->toBe(1);
        expect(($this->items)()->pluck('gid')->all())->toBe($before);
    });

    it('replaces a proof once and protects the published day', function () {
        $load = function (string $stage) {
            wa_loader_save_day($this->directory, wa_loader_day(['Roads'], $this->numbered, $stage));
            return Artisan::call('hansard:load-wa', ['paths' => [$this->directory]]);
        };
        expect($load('draft'))->toBe(0);
        Artisan::call('hansard:state-days', ['state' => 'wa']);
        expect(json_decode(Artisan::output(), true)['assembly'][WA_LOADER_DATE])->toBe('refresh');
        expect($load('published'))->toBe(0);
        expect($load('draft'))->toBe(1);
        Artisan::call('hansard:state-days', ['state' => 'wa']);
        expect(json_decode(Artisan::output(), true)['assembly'][WA_LOADER_DATE])->toBe('final');
    });

    it('rejects invalid dates and mismatched transcripts', function (string $date, string $code) {
        wa_loader_save_day($this->directory, wa_loader_day(['Roads'], $this->numbered));
        File::put($this->directory . '/event.json', json_encode(['sittingDate' => $date, 'houseCode' => $code]));
        expect(Artisan::call('hansard:load-wa', ['paths' => [$this->directory]]))->toBe(1);
        expect(($this->items)())->toHaveCount(0);
    })->with([['2026-02-31', 'lh'], ['2026-11-25', 'lh'], [WA_LOADER_DATE, 'uh']]);
});

it('matches a former WA name only while the same person is sitting', function () {
    wa_loader_member(100060, WaChamber::LegislativeCouncil, 'Austin Letts', 'Trump');
    $xml = wa_loader_day(['Roads'], wa_loader_talker('Hon Ben Dawkins', '', 'A question.'));
    wa_loader_save_day($this->directory, str_replace('Legislative Assembly', 'Legislative Council', $xml));
    File::put($this->directory . '/event.json', json_encode(['sittingDate' => WA_LOADER_DATE, 'houseCode' => 'uh']));
    expect($this->loader->load($this->directory)['members'])->toBe(1);
    expect(Hansard::onDay(702, WA_LOADER_DATE)->where('speaker_id', 8100062)->count())->toBe(1);
});

it('uses register initials only for a sitting member', function () {
    wa_loader_member(7820, WaChamber::LegislativeAssembly, 'Stuart', 'Aubrey');
    $talkers = wa_loader_talker('Mr S.N. AUBREY', '', 'A question.') . wa_loader_talker('Mr R.H. COOK', '', 'An answer.');
    wa_loader_save_day($this->directory, wa_loader_day(['Roads'], $talkers));
    expect($this->loader->load($this->directory)['unmatched'])->toBe(['Mr R.H. COOK']);
    expect(Hansard::onDay(701, WA_LOADER_DATE)->where('speaker_id', 8007821)->count())->toBe(1);
});
