<?php

/**
 * @file
 * Loading a saved NSW sitting day into the database. The days are made up, with fictional people.
 */

require_once __DIR__ . '/../bootstrap.php';

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use OpenAustralia\TWFY\Enums\State;
use OpenAustralia\TWFY\Models\Epobject;
use OpenAustralia\TWFY\Models\Hansard;
use OpenAustralia\TWFY\Models\Member;
use OpenAustralia\TWFY\NswImport\NswChamber;
use OpenAustralia\TWFY\NswImport\NswDay;
use OpenAustralia\TWFY\NswImport\NswDayLoader;
use OpenAustralia\TWFY\NswImport\NswImportException;
use OpenAustralia\TWFY\States\StateMembers;
use OpenAustralia\TWFY\States\StateStint;
use OpenAustralia\TWFY\XmlImport\HansardRowWriter;
use OpenAustralia\TWFY\XmlImport\Messages;

uses(TransactionalTestCase::class);

const NSW_LOADER_DATE = '2026-03-05';

/**
 * A fragment with a heading and one speech by member 7.
 */
function nsw_loader_fragment(string $heading, string $text): string {
    return '<hansard><chamber.xscript><fragment.data><proceeding><proceedinginfo><text>Bills</text></proceedinginfo>'
      . '<topic><speech><talk.start><talker><id>7</id><name>Ms ADA EXAMPLE</name><electorate>Exampleton</electorate>'
      . '</talker></talk.start></speech></topic></proceeding></fragment.data><fragment.text><body>'
      . '<p class="SubDebate-H" xmlns="http://www.w3.org/1999/xhtml"><span>' . $heading . '</span></p>'
      . '<p class="Normal-P" xmlns="http://www.w3.org/1999/xhtml"><span class="Normal-H">'
      . '<span class="MemberSpeech-H" data-value="7">Ms ADA EXAMPLE</span><span class="GeneralBold-H"> (</span>'
      . '<span class="Electorate-H">Exampleton</span><span class="GeneralBold-H">) (</span>'
      . '<span class="Time-H">10:24</span><span class="HiddenTime-H">:27</span><span class="GeneralBold-H">):</span> '
      . $text . '</span></p></body></fragment.text></chamber.xscript></hansard>';
}

/**
 * Saves a day like fetch-nsw.rb does, with a topic for each fragment.
 *
 * @param string $directory
 *   Where to save it.
 * @param array<string, string> $fragments
 *   Each topic's id and fragment.
 */
function nsw_loader_save_day(string $directory, array $fragments): void {
    File::ensureDirectoryExists($directory . '/fragments');
    File::put($directory . '/event.json', json_encode([
        'date' => NSW_LOADER_DATE,
        'Chamber' => 'Legislative Assembly',
        'PdfDocId' => 'HANSARD-1-20',
        'TocDocId' => 'HANSARD-1-10',
        'Uncorrected' => true,
    ]));
    $topics = '';
    foreach (array_keys($fragments) as $uid) {
        $topics .= '<topic uid="' . $uid . '"><topicinfo><text>A topic</text></topicinfo></topic>';
    }
    File::put($directory . '/toc.xml', '<hansard.toc><proceeding><proceedinginfo><text>Bills</text></proceedinginfo>' . $topics . '</proceeding></hansard.toc>');
    foreach ($fragments as $uid => $fragment) {
        File::put($directory . '/fragments/' . $uid . '.xml', $fragment);
    }
}

beforeEach(function () {
    $this->directory = sys_get_temp_dir() . '/nsw-loader-spec-' . uniqid();
    $this->loader = new NswDayLoader(new HansardRowWriter(new Messages(true), true));
    $this->items = fn (): int => Hansard::onDay(NswChamber::LegislativeAssembly->value, NSW_LOADER_DATE)->count();
});

afterEach(function () {
    File::deleteDirectory($this->directory);
});

describe('NswDayLoader::load()', function () {
    describe('with a day not loaded before', function () {
        beforeEach(function () {
            nsw_loader_save_day($this->directory, ['A' => nsw_loader_fragment('First bill', 'I move.'), 'B' => nsw_loader_fragment('Second bill', 'I agree.')]);
            $this->result = $this->loader->load($this->directory);
        });

        it('writes a heading, a topic and a speech for each', function () {
            expect($this->result['items'])->toBe(5);
        });

        it('stores them', function () {
            expect(($this->items)())->toBe(5);
        });

        it('makes a row for the speaker', function () {
            expect(Member::find(StateMembers::memberId(State::NewSouthWales, 7, NswChamber::LegislativeAssembly))->full_name)->toBe('Ada Example');
        });

        it('counts the speaker once', function () {
            expect($this->result['members'])->toBe(1);
        });

        it('removes nothing', function () {
            expect($this->result['removed'])->toBe(0);
        });

        it('marks the items as a draft', function () {
            expect(Hansard::onDay(NswChamber::LegislativeAssembly->value, NSW_LOADER_DATE)->where('proof', false)->count())->toBe(0);
        });

        it('links the speech to its speaker', function () {
            expect(Hansard::onDay(NswChamber::LegislativeAssembly->value, NSW_LOADER_DATE)->where('htype', 12)->first()->speaker->constituency)->toBe('Exampleton');
        });
    });

    describe('with a topic that has no heading after one that has', function () {
        beforeEach(function () {
            $headless = preg_replace('/<p class="SubDebate-H".*?<\/p>/', '', nsw_loader_fragment('Unused', 'I object.'));
            nsw_loader_save_day($this->directory, ['A' => nsw_loader_fragment('First bill', 'I move.'), 'B' => $headless]);
            $this->loader->load($this->directory);
            $this->speeches = Hansard::onDay(NswChamber::LegislativeAssembly->value, NSW_LOADER_DATE)->where('htype', 12)->orderBy('hpos')->get();
        });

        it('puts the later speech under the major heading', function () {
            expect($this->speeches[1]->subsection_id)->toBe($this->speeches[1]->section_id);
        });
    });

    describe('with a speaker who is in the database', function () {
        beforeEach(function () {
            (new StateMembers(State::NewSouthWales))->save(new StateStint(StateMembers::memberId(State::NewSouthWales, 7, NswChamber::LegislativeAssembly), 7, NswChamber::LegislativeAssembly, 'Ms', 'Adaline', 'Example', 'Exampleton', 'Example Party', null, 'unknown', null, 'still_in_office'));
            nsw_loader_save_day($this->directory, ['A' => nsw_loader_fragment('First bill', 'I move.')]);
            $this->result = $this->loader->load($this->directory);
        });

        it('leaves their stored name alone', function () {
            expect(Member::find(StateMembers::memberId(State::NewSouthWales, 7, NswChamber::LegislativeAssembly))->first_name)->toBe('Adaline');
        });

        it('lists no one as missing from the files', function () {
            expect($this->result['unlisted'])->toBe([]);
        });
    });

    describe('with a speaker who changed party that day', function () {
        beforeEach(function () {
            $members = new StateMembers(State::NewSouthWales);
            $members->save(new StateStint(3000073, 7, NswChamber::LegislativeAssembly, 'Ms', 'Ada', 'Example', 'Exampleton', 'First Party', '2020-01-01', 'general_election', NSW_LOADER_DATE, 'changed_party'));
            $members->save(new StateStint(3000074, 7, NswChamber::LegislativeAssembly, 'Ms', 'Ada', 'Example', 'Exampleton', 'Second Party', NSW_LOADER_DATE, 'changed_party', null, 'still_in_office'));
            nsw_loader_save_day($this->directory, ['A' => nsw_loader_fragment('First bill', 'I move.')]);
            $this->result = $this->loader->load($this->directory);
        });

        it('attributes the speech to the later stint', function () {
            expect(Hansard::onDay(NswChamber::LegislativeAssembly->value, NSW_LOADER_DATE)->where('htype', 12)->first()->speaker_id)->toBe(3000074);
        });

        it('lists no one as missing from the files', function () {
            expect($this->result['unlisted'])->toBe([]);
        });
    });

    describe('with a speaker who is not in the database', function () {
        beforeEach(function () {
            nsw_loader_save_day($this->directory, ['A' => nsw_loader_fragment('First bill', 'I move.')]);
            $this->unlisted = $this->loader->load($this->directory)['unlisted'];
        });

        it('lists them as missing from the files', function () {
            expect(array_keys($this->unlisted))->toBe([7]);
        });

        it('gives the name the Hansard printed', function () {
            expect($this->unlisted[7])->toBe('Ms Ada Example');
        });
    });

    describe('with a speaker printed two ways', function () {
        it('saves the fullest name', function () {
            $fragment = preg_replace('/Ms ADA EXAMPLE/', 'Ms EXAMPLE', nsw_loader_fragment('First bill', 'I move.'), 1);
            nsw_loader_save_day($this->directory, ['A' => $fragment]);
            $this->loader->load($this->directory);

            expect(Member::find(StateMembers::memberId(State::NewSouthWales, 7, NswChamber::LegislativeAssembly))->first_name)->toBe('Ada');
        });
    });

    describe('with a speaker printed only as an office', function () {
        beforeEach(function () {
            $fragment = str_replace('Ms ADA EXAMPLE', 'The PRESIDENT', nsw_loader_fragment('First bill', 'I move.'));
            nsw_loader_save_day($this->directory, ['A' => $fragment]);
            $this->result = $this->loader->load($this->directory);
        });

        it('makes no member row', function () {
            expect(Member::where('last_name', 'The President')->count())->toBe(0);
        });

        it('shows the office as printed', function () {
            expect(Epobject::where('body', 'like', '%unknownspeaker%')->where('body', 'like', '%The PRESIDENT%')->count())->toBe(1);
        });

        it('still lists them as missing from the files', function () {
            expect($this->result['unlisted'])->toBe([7 => 'The President']);
        });

        it('does not count them as a member', function () {
            expect($this->result['members'])->toBe(0);
        });
    });

    describe('when the same day is loaded again', function () {
        it('leaves the same items', function () {
            nsw_loader_save_day($this->directory, ['A' => nsw_loader_fragment('First bill', 'I move.')]);
            $this->loader->load($this->directory);
            $this->loader->load($this->directory);

            expect(($this->items)())->toBe(3);
        });
    });

    describe('when a topic has gone from the day', function () {
        beforeEach(function () {
            nsw_loader_save_day($this->directory, ['A' => nsw_loader_fragment('First bill', 'I move.'), 'B' => nsw_loader_fragment('Second bill', 'I agree.')]);
            $this->loader->load($this->directory);
            File::deleteDirectory($this->directory);
            nsw_loader_save_day($this->directory, ['A' => nsw_loader_fragment('First bill', 'I move.')]);
            $this->result = $this->loader->load($this->directory);
        });

        it('removes its items', function () {
            expect($this->result['removed'])->toBe(2);
        });

        it('keeps the other items', function () {
            expect(($this->items)())->toBe(3);
        });

        it('removes the text of the items too', function () {
            expect(Epobject::whereIn('epobject_id', Hansard::pluck('epobject_id'))->count())->toBe(3);
        });
    });

    describe('when a topic\'s fragment was not saved', function () {
        it('counts it as missing', function () {
            nsw_loader_save_day($this->directory, ['A' => nsw_loader_fragment('First bill', 'I move.'), 'B' => nsw_loader_fragment('Second bill', 'I agree.')]);
            File::delete($this->directory . '/fragments/B.xml');

            expect($this->loader->load($this->directory)['missing'])->toBe(1);
        });
    });

    describe('when a missing topic\'s fragment is saved later', function () {
        beforeEach(function () {
            $this->thirdGid = fn (): string => Hansard::onDay(NswChamber::LegislativeAssembly->value, NSW_LOADER_DATE)->with('epobject')->get()
              ->first(fn (Hansard $item): bool => str_contains((string) $item->epobject->body, 'I third.'))->gid;
            nsw_loader_save_day($this->directory, [
                'A' => nsw_loader_fragment('First bill', 'I move.'),
                'B' => nsw_loader_fragment('Second bill', 'I agree.'),
                'C' => nsw_loader_fragment('Third bill', 'I third.'),
            ]);
            File::delete($this->directory . '/fragments/B.xml');
            $this->loader->load($this->directory);
            $this->before = ($this->thirdGid)();
            File::put($this->directory . '/fragments/B.xml', nsw_loader_fragment('Second bill', 'I agree.'));
            $this->loader->load($this->directory);
        });

        it('keeps the later topic\'s gid', function () {
            expect(($this->thirdGid)())->toBe($this->before);
        });

        it('leaves no old items behind', function () {
            expect(($this->items)())->toBe(7);
        });
    });

    describe('when a stored topic\'s fragment is not saved', function () {
        beforeEach(function () {
            nsw_loader_save_day($this->directory, ['A' => nsw_loader_fragment('First bill', 'I move.'), 'B' => nsw_loader_fragment('Second bill', 'I agree.')]);
            $this->loader->load($this->directory);
            File::delete($this->directory . '/fragments/B.xml');
            $this->result = $this->loader->load($this->directory);
        });

        it('keeps its items', function () {
            expect(($this->items)())->toBe(5);
        });

        it('removes nothing', function () {
            expect($this->result['removed'])->toBe(0);
        });
    });

    describe('when a day fails part way', function () {
        it('changes nothing', function () {
            nsw_loader_save_day($this->directory, ['A' => nsw_loader_fragment('First bill', 'I move.')]);
            File::put($this->directory . '/toc.xml', 'not xml');
            $connection = Hansard::query()->getConnection();

            try {
                $connection->transaction(fn () => $this->loader->load($this->directory));
            } catch (NswImportException) {
                // The load fails, and the transaction rolls it back.
            }

            expect(($this->items)())->toBe(0);
        });
    });
});

describe('NswDay::fromDirectory()', function () {
    describe('with a saved day', function () {
        it('reads the chamber', function () {
            nsw_loader_save_day($this->directory, ['A' => nsw_loader_fragment('First bill', 'I move.')]);

            expect(NswDay::fromDirectory($this->directory)->chamber)->toBe(NswChamber::LegislativeAssembly);
        });
    });
});

describe('hansard:load-nsw with two days', function () {
    beforeEach(function () {
        nsw_loader_save_day($this->directory . '/later', ['A' => nsw_loader_fragment('First bill', 'I move.')]);
        File::put($this->directory . '/later/event.json', json_encode([
            'date' => '2026-03-12',
'Chamber' => 'Legislative Council',
'PdfDocId' => 'HANSARD-2-20',
'TocDocId' => 'HANSARD-2-10',
'Uncorrected' => false,
        ]));
        nsw_loader_save_day($this->directory . '/earlier', ['A' => nsw_loader_fragment('First bill', 'I move.')]);
        $this->exit = Artisan::call('hansard:load-nsw', ['paths' => [$this->directory]]);
    });

    it('loads both', function () {
        expect($this->exit)->toBe(0);
    });

    it('says which day it is loading', function () {
        expect(Artisan::output())->toContain('Loading 2026-03-05');
    });

    it('loads the earlier day first', function () {
        $output = Artisan::output();

        expect(strpos($output, '2026-03-05'))->toBeLessThan(strpos($output, '2026-03-12'));
    });

    it('loads only the days in the range', function () {
        Artisan::call('hansard:load-nsw', ['paths' => [$this->directory], '--from' => '2026-03-10']);

        expect(Artisan::output())->not->toContain('2026-03-05');
    });
});

describe('hansard:load-nsw', function () {
    describe('with a folder it cannot read beside a good day', function () {
        beforeEach(function () {
            nsw_loader_save_day($this->directory . '/good', ['A' => nsw_loader_fragment('First bill', 'I move.')]);
            File::ensureDirectoryExists($this->directory . '/bad');
            File::put($this->directory . '/bad/event.json', 'not json');
            $this->exit = Artisan::call('hansard:load-nsw', ['paths' => [$this->directory]]);
        });

        it('still loads the good day', function () {
            expect(($this->items)())->toBe(3);
        });

        it('fails the command', function () {
            expect($this->exit)->toBe(1);
        });
    });
});

describe('hansard:state-days', function () {
    it('distinguishes chambers and only skips days with exclusively final rows', function () {
        nsw_loader_save_day($this->directory, ['A' => nsw_loader_fragment('First bill', 'I move.')]);
        $this->loader->load($this->directory);
        $rows = Hansard::onDay(NswChamber::LegislativeAssembly->major(), NSW_LOADER_DATE);
        $inventory = function () {
            expect(Artisan::call('hansard:state-days', ['state' => 'nsw']))->toBe(0);
            return json_decode(Artisan::output(), true, 512, JSON_THROW_ON_ERROR);
        };
        expect($inventory())->toBe(['assembly' => [NSW_LOADER_DATE => 'refresh'], 'council' => []]);
        $rows->update(['proof' => false]);
        expect($inventory()['assembly'][NSW_LOADER_DATE])->toBe('final');
        Artisan::call('hansard:state-days', ['state' => 'nsw', '--counts' => true, '--date' => NSW_LOADER_DATE]);
        $days = json_decode(Artisan::output(), true, 512, JSON_THROW_ON_ERROR);
        expect($days['assembly'][NSW_LOADER_DATE])->toBe(['status' => 'final', 'count' => $rows->count()]);
        $rows->firstOrFail()->update(['proof' => null]);
        expect($inventory()['assembly'][NSW_LOADER_DATE])->toBe('refresh');
    });

    it('rejects an unknown parliament', function () {
        expect(Artisan::call('hansard:state-days', ['state' => 'unknown']))->toBe(1);
    });
});
