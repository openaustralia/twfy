<?php

/**
 * @file
 * The command that loads a state's members files into the member table, for New South Wales, Tasmania and Western Australia. The people
 * are made up.
 */

require_once __DIR__.'/../bootstrap.php';

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use OpenAustralia\TWFY\Enums\State;
use OpenAustralia\TWFY\Models\Hansard;
use OpenAustralia\TWFY\Models\Member;
use OpenAustralia\TWFY\Models\Memberinfo;
use OpenAustralia\TWFY\NswImport\NswChamber;
use OpenAustralia\TWFY\Parliament\Houses;
use OpenAustralia\TWFY\States\StateMembers;
use OpenAustralia\TWFY\TasImport\TasChamber;
use OpenAustralia\TWFY\WaImport\WaChamber;

uses(TransactionalTestCase::class);

const NSW_COMMAND_MEMBERS = "member id,nsw id,name,chamber,electorate,party,date of election,type of election,date ceased to be a member,reason\n";

beforeEach(function () {
    $this->directory = sys_get_temp_dir().'/nsw-members-command-'.uniqid();
    File::ensureDirectoryExists($this->directory);
    $this->files = function (string $people, string $members): void {
        File::put($this->directory.'/people.csv', "nsw id,title,first name,last name\n".$people);
        File::put($this->directory.'/members.csv', NSW_COMMAND_MEMBERS.$members);
    };
    $this->run = fn (): int => Artisan::call('hansard:load-state-members', ['state' => 'nsw', 'directory' => $this->directory]);
    $this->member = fn (int $id): ?Member => Member::find(StateMembers::memberId(State::NewSouthWales, $id, NswChamber::LegislativeAssembly));
});

afterEach(function () {
    File::deleteDirectory($this->directory);
});

describe('hansard:load-state-members', function () {
    describe('with good files', function () {
        beforeEach(function () {
            ($this->files)("7,Ms,Ada,Example\n8,Mr,Bo,Sample\n", "3000071,7,Ada Example,Legislative Assembly,Exampleton,Example Party,25.3.2023,,,\n3000081,8,Bo Sample,Legislative Assembly,Sampleford,,,,,\n");
            $this->exit = ($this->run)();
        });

        it('succeeds', function () {
            expect($this->exit)->toBe(0);
        });

        it('saves each member', function () {
            expect(($this->member)(7)->party.($this->member)(8)->constituency)->toBe('Example PartySampleford');
        });

        it('says how many it saved', function () {
            expect(Artisan::output())->toContain('Members saved');
        });

        it('names each member as it saves them', function () {
            expect(Artisan::output())->toContain('Ms Ada Example');
        });
    });

    describe('when run again after a change', function () {
        it('replaces the stored member', function () {
            ($this->files)("7,Ms,Ada,Example\n", "3000071,7,Ada Example,Legislative Assembly,Exampleton,Old Party,,,,\n");
            ($this->run)();
            ($this->files)("7,Ms,Ada,Example\n", "3000071,7,Ada Example,Legislative Assembly,Exampleton,New Party,,,,\n");
            ($this->run)();

            expect(($this->member)(7)->party)->toBe('New Party');
        });
    });

    describe('with a person who has no name yet', function () {
        beforeEach(function () {
            ($this->files)("7,Ms,Ada,Example\n23,,,\n", "3000071,7,Ada Example,Legislative Assembly,Exampleton,,,,,\n3000231,23,,Legislative Assembly,,,,,,\n");
            $this->exit = ($this->run)();
        });

        it('does not save them', function () {
            expect(($this->member)(23))->toBeNull();
        });

        it('says who was left out', function () {
            expect(Artisan::output())->toContain('nsw id 23');
        });

        it('still saves the others', function () {
            expect(($this->member)(7))->not->toBeNull();
        });
    });

    describe('with a mistake in a file', function () {
        beforeEach(function () {
            ($this->files)("7,Ms,Ada,Example\n", "3000071,7,Ada Example,Legislative Assembly,Exampleton,,,,,\n3000072,7,Ada Example,Legislative Council,,,,defeated,,\n");
            $this->exit = ($this->run)();
        });

        it('fails', function () {
            expect($this->exit)->toBe(1);
        });

        it('says where the mistake is', function () {
            expect(Artisan::output())->toContain('members.csv line 3');
        });

        it('saves nothing', function () {
            expect(($this->member)(7))->toBeNull();
        });
    });

    describe('with a folder that has no files', function () {
        it('fails', function () {
            File::deleteDirectory($this->directory);

            expect(($this->run)())->toBe(1);
        });
    });

    describe('with a state it does not load', function () {
        it('fails', function () {
            expect(Artisan::call('hansard:load-state-members', ['state' => 'qld', 'directory' => $this->directory]))->toBe(1);
        });
    });
});

describe('hansard:load-state-members --prune', function () {
    beforeEach(function () {
        ($this->files)("7,Ms,Ada,Example\n", "3000071,7,Ada Example,Legislative Assembly,Exampleton,,1.1.2000,,1.1.2004,\n3000073,7,Ada Example,Legislative Assembly,,,1.1.2004,,20.1.2004,\n");
        ($this->run)();
        ($this->files)("7,Ms,Ada,Example\n", "3000071,7,Ada Example,Legislative Assembly,Exampleton,New Party,1.1.2000,,1.1.2004,\n");
        $this->prune = fn (array $options = []): int => Artisan::call('hansard:load-state-members', ['state' => 'nsw', 'directory' => $this->directory, '--prune' => true] + $options);
    });

    describe('when a row has left the files', function () {
        it('deletes it', function () {
            ($this->prune)();

            expect(Member::find(3000073))->toBeNull();
        });

        it('deletes its memberinfo', function () {
            Memberinfo::create(['member_id' => 3000073, 'data_key' => 'spec_key', 'data_value' => 'spec']);
            ($this->prune)();

            expect(Memberinfo::where('member_id', 3000073)->exists())->toBeFalse();
        });

        it('names it', function () {
            ($this->prune)();

            expect(Artisan::output())->toContain('deleted 3000073');
        });

        it('keeps the rows still in the files', function () {
            ($this->prune)();

            expect(Member::find(3000071))->not->toBeNull();
        });
    });

    describe('when a speech is by the row', function () {
        beforeEach(function () {
            Hansard::create(['epobject_id' => 990731, 'gid' => 'uk.org.publicwhip/nsw/2004-01-10.1.1', 'major' => 1, 'hdate' => '2004-01-10', 'speaker_id' => 3000073]);
            ($this->prune)();
        });

        it('keeps it', function () {
            expect(Member::find(3000073))->not->toBeNull();
        });

        it('says why', function () {
            expect(Artisan::output())->toContain('kept, has speeches 3000073');
        });
    });

    describe('when members.csv has only its header', function () {
        beforeEach(function () {
            ($this->files)("7,Ms,Ada,Example\n", '');
            $this->exit = ($this->prune)();
        });

        it('fails', function () {
            expect($this->exit)->toBe(1);
        });

        it('deletes nothing', function () {
            expect(Member::find(3000073))->not->toBeNull();
        });
    });

    describe('with --dry-run', function () {
        beforeEach(function () {
            $this->exit = ($this->prune)(['--dry-run' => true]);
        });

        it('succeeds', function () {
            expect($this->exit)->toBe(0);
        });

        it('deletes nothing', function () {
            expect(Member::find(3000073))->not->toBeNull();
        });

        it('saves nothing', function () {
            expect(Member::find(3000071)->party)->toBe('');
        });

        it('names what it would delete', function () {
            expect(Artisan::output())->toContain('would delete 3000073');
        });
    });

    describe('with --dry-run alone', function () {
        it('fails', function () {
            expect(Artisan::call('hansard:load-state-members', ['state' => 'nsw', 'directory' => $this->directory, '--dry-run' => true]))->toBe(1);
        });
    });
});

describe('hansard:load-state-members without --prune', function () {
    it('keeps a row that has left the files', function () {
        ($this->files)("7,Ms,Ada,Example\n", "3000071,7,Ada Example,Legislative Assembly,Exampleton,,1.1.2000,,1.1.2004,\n3000073,7,Ada Example,Legislative Assembly,,,1.1.2004,,20.1.2004,\n");
        ($this->run)();
        ($this->files)("7,Ms,Ada,Example\n", "3000071,7,Ada Example,Legislative Assembly,Exampleton,,1.1.2000,,1.1.2004,\n");
        ($this->run)();

        expect(Member::find(3000073))->not->toBeNull();
    });
});

describe('hansard:load-state-members with links', function () {
    beforeEach(function () {
        ($this->files)("7,Ms,Ada,Example\n", "3000071,7,Ada Example,Legislative Assembly,Exampleton,,,,,\n");
        File::put($this->directory.'/person-links.csv', "person id,state,state id,name\n10555,NSW,7,Ada Example\n");
        $this->runLinked = fn (): int => Artisan::call('hansard:load-state-members', ['state' => 'nsw', 'directory' => $this->directory, '--links' => $this->directory.'/person-links.csv']);
    });

    it('saves them under the linked person', function () {
        ($this->runLinked)();

        expect(($this->member)(7)->person_id)->toBe(10555);
    });

    it('moves one saved before the link', function () {
        ($this->run)();
        ($this->runLinked)();

        expect(($this->member)(7)->person_id)->toBe(10555);
    });

    it('names a mistake in the links', function () {
        File::put($this->directory.'/person-links.csv', "person id,state,state id,name\nten,NSW,7,Ada Example\n");

        expect(($this->runLinked)())->toBe(1);
    });
});

it('loads both Tasmanian houses under one person', function () {
    File::put($this->directory.'/people.csv', "tas id,title,first name,last name\n9912,,Ada,Example\n");
    File::put($this->directory.'/members.csv', str_replace('nsw id', 'tas id', NSW_COMMAND_MEMBERS)
      ."9099122,9912,Ada Example,Legislative Council,Hobart,Independent,4.5.2002,general_election,1.3.2014,resigned\n"
      ."9099121,9912,Ada Example,House of Assembly,Clark,Independent,15.3.2014,general_election,,\n");

    expect(Artisan::call('hansard:load-state-members', ['state' => 'tas', 'directory' => $this->directory]))->toBe(0);
    expect(Member::where('person_id', 9009912)->orderBy('member_id')->pluck('house', 'member_id')->all())
        ->toBe([9099121 => 13, 9099122 => 14]);
    expect(Houses::for(13))->toBe(TasChamber::HouseOfAssembly);
    expect(Houses::for(14))->toBe(TasChamber::LegislativeCouncil);
});

it('loads both Western Australian houses under one person on each run', function () {
    File::put($this->directory.'/people.csv', "wa id,title,first name,last name\n500010,Ms,Ada,Example\n");
    File::put($this->directory.'/members.csv', str_replace('nsw id', 'wa id', NSW_COMMAND_MEMBERS)
      ."8500011,500010,Ada Example,Legislative Assembly,Exampleton,,1.2.2010,,1.3.2021,\n"
      ."8500012,500010,Ada Example,Legislative Council,Western Australia,,22.5.2025,,,\n");

    $args = ['state' => 'wa', 'directory' => $this->directory];
    expect(Artisan::call('hansard:load-state-members', $args))->toBe(0);
    expect(Artisan::call('hansard:load-state-members', $args))->toBe(0);
    expect(Member::where('person_id', 8500010)->orderBy('member_id')->pluck('house', 'member_id')->all())
        ->toBe([8500011 => 11, 8500012 => 12]);
    expect(StateMembers::storedPersonId(State::WesternAustralia, 500009))->toBeNull();
    expect(Houses::for(11))->toBe(WaChamber::LegislativeAssembly);
    expect(Houses::for(12))->toBe(WaChamber::LegislativeCouncil);
});
