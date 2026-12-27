<?php

/**
 * @file
 * Reading a state's members files and checking them, mostly for Victoria. The people are made up.
 */

use Illuminate\Support\Facades\File;
use OpenAustralia\TWFY\Enums\State;
use OpenAustralia\TWFY\NswImport\NswChamber;
use OpenAustralia\TWFY\States\StateImportException;
use OpenAustralia\TWFY\States\StateMembers;
use OpenAustralia\TWFY\States\StateMembersCsv;
use OpenAustralia\TWFY\VicImport\VicChamber;
use OpenAustralia\TWFY\WaImport\WaChamber;

const VIC_CSV_PEOPLE = "vic id,title,first name,last name\n7,Ms,Ada,Example\n9,The Hon,Bo,Sample\n";
const VIC_CSV_HEADER = "member id,vic id,name,chamber,electorate,party,date of election,type of election,date ceased to be a member,reason\n";
const VIC_CSV_MEMBERS = VIC_CSV_HEADER
  . "4000071,7,Ada Example,Legislative Assembly,Exampleton,Example Party,25.3.2023,by_election,,\n"
  . "4000092,9,Bo Sample,Legislative Council,,,,,1.4.2024,resigned\n";

beforeEach(function () {
    $this->directory = sys_get_temp_dir() . '/vic-csv-spec-' . uniqid();
    File::ensureDirectoryExists($this->directory);
    $this->write = function (string $people = VIC_CSV_PEOPLE, string $members = VIC_CSV_MEMBERS): void {
        File::put($this->directory . '/people.csv', $people);
        File::put($this->directory . '/members.csv', $members);
    };
    $this->read = fn (): array => (new StateMembersCsv(State::Victoria))->read($this->directory);
    $this->readRaw = function (string $rows): array {
        ($this->write)(VIC_CSV_PEOPLE, VIC_CSV_HEADER . $rows);
        return ($this->read)();
    };
    // Gives each row a member id of its own, as most specs do not care what they are.
    $this->readRows = function (string $rows): array {
        $lines = array_map(fn (int $number, string $line): string => (4000000 + (int) $line * 10 + $number + 1) . ',' . $line, array_keys($lines = explode("\n", trim($rows))), $lines);
        return ($this->readRaw)(implode("\n", $lines) . "\n");
    };
});

afterEach(function () {
    File::deleteDirectory($this->directory);
});

it('only builds WA register links for register IDs', function () {
    expect(State::WesternAustralia->parliamentUrl(900010))->toBeNull();
    expect(State::WesternAustralia->parliamentUrl(900450))->toBeNull();
    expect(State::WesternAustralia->parliamentUrl(500010))->toContain('viewMemberFMID/500010?OpenDocument');
});

describe('StateMembersCsv::read()', function () {
    describe('with good files', function () {
        beforeEach(function () {
            ($this->write)();
            $this->stints = ($this->read)();
        });

        it('reads a stint for each row', function () {
            expect($this->stints)->toHaveCount(2);
        });

        it('joins the person\'s name', function () {
            expect([$this->stints[1]->title, $this->stints[1]->first, $this->stints[1]->last])->toBe(['The Hon', 'Bo', 'Sample']);
        });

        it('reads the chamber', function () {
            expect($this->stints[0]->chamber)->toBe(VicChamber::LegislativeAssembly);
        });

        it('reads a date written d.m.yyyy', function () {
            expect($this->stints[0]->entered)->toBe('2023-03-25');
        });

        it('reads the type of election', function () {
            expect($this->stints[0]->enteredReason)->toBe('by_election');
        });

        it('reads a blank end as still in office', function () {
            expect([$this->stints[0]->left, $this->stints[0]->leftReason])->toBe([null, 'still_in_office']);
        });

        it('reads a blank start as unknown', function () {
            expect([$this->stints[1]->entered, $this->stints[1]->enteredReason])->toBe([null, 'unknown']);
        });

        it('reads an end date and its reason', function () {
            expect([$this->stints[1]->left, $this->stints[1]->leftReason])->toBe(['2024-04-01', 'resigned']);
        });
    });

    describe('with the columns in another order', function () {
        it('still reads them', function () {
            ($this->write)("last name,first name,title,vic id\n\nExample,Ada,Ms,7\n", "chamber,member id,vic id,name,electorate,party,date of election,type of election,date ceased to be a member,reason\nLegislative Assembly,4000071,7,Ada Example,Exampleton,,,,,\n");

            expect(($this->read)()[0]->last)->toBe('Example');
        });
    });

    describe('with a change of party', function () {
        beforeEach(function () {
            $this->stints = ($this->readRows)("7,Ada Example,Legislative Assembly,Exampleton,Example Party,1.1.2020,general_election,5.5.2022,changed_party\n7,Ada Example,Legislative Assembly,Exampleton,Other Party,5.5.2022,changed_party,,\n");
        });

        it('reads both stints', function () {
            expect($this->stints)->toHaveCount(2);
        });

        it('gives each its own member id', function () {
            expect([$this->stints[0]->memberId, $this->stints[1]->memberId])->toBe([4000071, 4000072]);
        });

        it('gives each its own party', function () {
            expect([$this->stints[0]->party, $this->stints[1]->party])->toBe(['Example Party', 'Other Party']);
        });
    });

    describe('with a mistake', function () {
        it('names an id missing from people.csv', function () {
            expect(fn () => ($this->readRows)("8,Nobody,Legislative Assembly,,,,,,\n"))->toThrow(StateImportException::class, 'members.csv line 2: vic id 8 is not in people.csv');
        });

        it('names a date not written d.m.yyyy', function () {
            expect(fn () => ($this->readRows)("7,Ada Example,Legislative Assembly,,,2023-03-25,,,\n"))->toThrow(StateImportException::class, "'2023-03-25' is not a date written d.m.yyyy");
        });

        it('names a date that does not exist', function () {
            expect(fn () => ($this->readRows)("7,Ada Example,Legislative Assembly,,,31.2.2023,,,\n"))->toThrow(StateImportException::class, "'31.2.2023' is not a date");
        });

        it('names a reason it does not accept', function () {
            expect(fn () => ($this->readRows)("7,Ada Example,Legislative Assembly,,,,defeated,,\n"))->toThrow(StateImportException::class, "'defeated' is not one of");
        });

        it('names a chamber it does not know', function () {
            expect(fn () => ($this->readRows)("7,Ada Example,House of Examples,,,,,,\n"))->toThrow(StateImportException::class, "'House of Examples' is not Legislative Assembly");
        });

        it('names an id that is not a number', function () {
            expect(fn () => ($this->readRows)("seven,Ada Example,Legislative Assembly,,,,,,\n"))->toThrow(StateImportException::class, "'seven' is not a number in the vic id column");
        });

        it('refuses a member id used twice', function () {
            expect(fn () => ($this->readRaw)("4000071,7,Ada Example,Legislative Assembly,,,,,,\n4000071,9,Bo Sample,Legislative Council,,,,,,\n"))->toThrow(StateImportException::class, 'member id 4000071 is already used on line 2');
        });

        it('names a member id that is not a number', function () {
            expect(fn () => ($this->readRaw)("abc,7,Ada Example,Legislative Assembly,,,,,,\n"))->toThrow(StateImportException::class, "'abc' is not a number in the member id column");
        });

        it('refuses two stints at the same time', function () {
            expect(fn () => ($this->readRows)("7,Ada Example,Legislative Assembly,,,1.1.2020,,,\n7,Ada Example,Legislative Council,,,1.1.2022,,,\n"))->toThrow(StateImportException::class, 'line 3: vic id 7 is a member at the same time on line 2');
        });

        it('refuses two stints with no dates', function () {
            expect(fn () => ($this->readRows)("7,Ada Example,Legislative Assembly,,,,,,\n7,Ada Example,Legislative Assembly,,,,,,\n"))->toThrow(StateImportException::class, 'is a member at the same time');
        });

        it('names a name that is not the person\'s', function () {
            expect(fn () => ($this->readRows)("7,Bo Sample,Legislative Assembly,,,,,,\n"))->toThrow(StateImportException::class, "the name 'Bo Sample' is not vic id 7's name in people.csv, 'Ada Example'");
        });

        it('ignores the case of a name', function () {
            expect(($this->readRows)("7,ADA EXAMPLE,Legislative Assembly,,,,,,\n"))->toHaveCount(1);
        });

        it('refuses a person listed twice', function () {
            ($this->write)(VIC_CSV_PEOPLE . "7,Ms,Ada,Example\n");

            expect($this->read)->toThrow(StateImportException::class, 'vic id 7 is listed twice');
        });

        it('names a column that is missing', function () {
            ($this->write)("vic id,title\n7,Ms\n");

            expect($this->read)->toThrow(StateImportException::class, 'people.csv needs the columns');
        });

        it('names a file that is missing', function () {
            expect(fn () => (new StateMembersCsv(State::Victoria))->read($this->directory . '/nowhere'))->toThrow(StateImportException::class, "Can't read");
        });
    });
});

describe('StateMembersCsv::read() dates of birth', function () {
    $people = "vic id,title,first name,last name,dob\n7,Ms,Ada,Example,1960-05-04\n9,The Hon,Bo,Sample,\n";

    it('reads a date of birth', function () use ($people) {
        ($this->write)($people);

        expect(($this->read)()[0]->dob)->toBe('1960-05-04');
    });

    it('reads a blank one as null', function () use ($people) {
        ($this->write)($people);

        expect(($this->read)()[1]->dob)->toBeNull();
    });

    it('reads null without the column', function () {
        ($this->write)();

        expect(($this->read)()[0]->dob)->toBeNull();
    });

    it('names one not written YYYY-MM-DD', function () {
        ($this->write)("vic id,title,first name,last name,dob\n7,Ms,Ada,Example,1960\n9,The Hon,Bo,Sample,\n");

        expect($this->read)->toThrow(StateImportException::class, "'1960' is not a date of birth written YYYY-MM-DD, for vic id 7");
    });

    it('names one that does not exist', function () {
        ($this->write)("vic id,title,first name,last name,dob\n7,Ms,Ada,Example,1960-02-30\n9,The Hon,Bo,Sample,\n");

        expect($this->read)->toThrow(StateImportException::class, "'1960-02-30' is not a date of birth");
    });
});

describe('StateMembersCsv::read() member ids', function () {
    it('refuses a member id outside the range', function () {
        ($this->write)(VIC_CSV_PEOPLE, VIC_CSV_HEADER . "4000092,7,Ada Example,Legislative Assembly,,,,,,\n");

        expect($this->read)->toThrow(StateImportException::class, 'member id 4000092 is not 4000071 to 4000079');
    });
});

describe('StateMembersCsv::links()', function () {
    beforeEach(function () {
        $this->links = function (string $rows): array {
            File::put($this->directory . '/person-links.csv', "person id,state,state id,name\n" . $rows);
            return (new StateMembersCsv(State::Victoria))->links($this->directory . '/person-links.csv');
        };
    });

    it('keeps a linked member\'s person id', function () {
        expect(($this->links)("10555,VIC,7,Ada Example\n"))->toBe([7 => 10555]);
    });

    it('leaves out rows for other states', function () {
        expect(($this->links)("10555,NSW,7,Ada Example\n"))->toBe([]);
    });

    it('links nobody when there is no file', function () {
        expect((new StateMembersCsv(State::Victoria))->links($this->directory . '/nowhere.csv'))->toBe([]);
    });

    it('refuses a member listed twice', function () {
        expect(fn () => ($this->links)("10555,VIC,7,Ada Example\n10556,VIC,7,Ada Example\n"))->toThrow(StateImportException::class, 'person-links.csv line 3: vic id 7 is listed twice');
    });

    it('refuses a person id that isn\'t a number', function () {
        expect(fn () => ($this->links)("ten,VIC,7,Ada Example\n"))->toThrow(StateImportException::class, "'ten' is not a number in the person id column");
    });
});

describe('StateMembersCsv::read() for NSW', function () {
    it('reads the NSW chamber', function () {
        ($this->write)("nsw id,title,first name,last name\n7,Ms,Ada,Example\n", str_replace('vic id', 'nsw id', VIC_CSV_HEADER) . "3000072,7,Ada Example,Legislative Council,,,,,,\n");

        expect((new StateMembersCsv(State::NewSouthWales))->read($this->directory)[0]->chamber)->toBe(NswChamber::LegislativeCouncil);
    });
});

it('keeps the Western Australian register id when numbering periods', function () {
    ($this->write)("wa id,title,first name,last name\n500010,Ms,Ada,Example\n",
        str_replace('vic id', 'wa id', VIC_CSV_HEADER) . "8500012,500010,Ada Example,Legislative Council,Western Australia,,22.5.2025,,,\n");
    $wa = State::WesternAustralia;
    $stint = (new StateMembersCsv($wa))->read($this->directory)[0];

    expect($stint->chamber)->toBe(WaChamber::LegislativeCouncil);
    expect(State::chamberForMajor(701))->toBe(WaChamber::LegislativeAssembly);
    expect(State::chamberForMajor(702))->toBe($stint->chamber);
    expect(StateMembers::memberId($wa, 500010, $stint->chamber))->toBe($stint->memberId);
    expect(StateMembers::stateIdOfMember($wa, 8500013))->toBe(500010);
    expect($wa->parliamentUrl($stint->stateId))->toEndWith('/viewMemberFMID/500010?OpenDocument');
});

it('rejects a Tasmanian member ID in the ACT range', function () {
    ($this->write)("tas id,title,first name,last name\n100001,Ms,Ada,Example\n",
        str_replace('vic id', 'tas id', VIC_CSV_HEADER) . "10000011,100001,Ada Example,House of Assembly,Clark,,1.1.2024,,,\n");
    expect(fn () => (new StateMembersCsv(State::Tasmania))->read($this->directory))
      ->toThrow(StateImportException::class, 'tas id 100001');
});

it('rejects Western Australian ids that would overlap another range', function (int $id) {
    ($this->write)("wa id,title,first name,last name\n$id,Ms,Ada,Example\n",
        str_replace('vic id', 'wa id', VIC_CSV_HEADER) . (8000001 + $id) . ",$id,Ada Example,Legislative Assembly,Exampleton,,,,,\n");
    expect(fn () => (new StateMembersCsv(State::WesternAustralia))->read($this->directory))
      ->toThrow(StateImportException::class, "wa id $id");
})->with([500011, 1000000]);
