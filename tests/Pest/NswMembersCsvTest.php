<?php

/**
 * @file
 * Reading the NSW members files and checking them. The people are made up.
 */

use Illuminate\Support\Facades\File;
use OpenAustralia\TWFY\NswImport\NswChamber;
use OpenAustralia\TWFY\NswImport\NswMembersCsv;

const NSW_CSV_PEOPLE = "nsw id,title,first name,last name\n7,Ms,Ada,Example\n9,The Hon,Bo,Sample\n";
const NSW_CSV_HEADER = "nsw id,name,chamber,electorate,party,date of election,type of election,date ceased to be a member,reason\n";
const NSW_CSV_MEMBERS = NSW_CSV_HEADER
  . "7,Ada Example,Legislative Assembly,Exampleton,Example Party,25.3.2023,by_election,,\n"
  . "9,Bo Sample,Legislative Council,,,,,1.4.2024,resigned\n";

beforeEach(function () {
    $this->directory = sys_get_temp_dir() . '/nsw-csv-spec-' . uniqid();
    File::ensureDirectoryExists($this->directory);
    $this->write = function (string $people = NSW_CSV_PEOPLE, string $members = NSW_CSV_MEMBERS): void {
        File::put($this->directory . '/people.csv', $people);
        File::put($this->directory . '/members.csv', $members);
    };
    $this->read = fn (): array => (new NswMembersCsv())->read($this->directory);
    $this->readRows = function (string $rows): array {
        ($this->write)(NSW_CSV_PEOPLE, NSW_CSV_HEADER . $rows);
        return ($this->read)();
    };
});

afterEach(function () {
    File::deleteDirectory($this->directory);
});

describe('NswMembersCsv::read()', function () {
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
            expect($this->stints[0]->chamber)->toBe(NswChamber::LegislativeAssembly);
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
            ($this->write)("last name,first name,title,nsw id\n\nExample,Ada,Ms,7\n", "chamber,nsw id,name,electorate,party,date of election,type of election,date ceased to be a member,reason\nLegislative Assembly,7,Ada Example,Exampleton,,,,,\n");

            expect(($this->read)()[0]->last)->toBe('Example');
        });
    });

    describe('with a mistake', function () {
        it('names an id missing from people.csv', function () {
            expect(fn () => ($this->readRows)("8,Nobody,Legislative Assembly,,,,,,\n"))->toThrow(RuntimeException::class, 'members.csv line 2: nsw id 8 is not in people.csv');
        });

        it('names a date not written d.m.yyyy', function () {
            expect(fn () => ($this->readRows)("7,Ada Example,Legislative Assembly,,,2023-03-25,,,\n"))->toThrow(RuntimeException::class, "'2023-03-25' is not a date written d.m.yyyy");
        });

        it('names a date that does not exist', function () {
            expect(fn () => ($this->readRows)("7,Ada Example,Legislative Assembly,,,31.2.2023,,,\n"))->toThrow(RuntimeException::class, "'31.2.2023' is not a date");
        });

        it('names a reason it does not accept', function () {
            expect(fn () => ($this->readRows)("7,Ada Example,Legislative Assembly,,,,defeated,,\n"))->toThrow(RuntimeException::class, "'defeated' is not one of");
        });

        it('names a chamber it does not know', function () {
            expect(fn () => ($this->readRows)("7,Ada Example,House of Examples,,,,,,\n"))->toThrow(RuntimeException::class, "'House of Examples' is not Legislative Assembly");
        });

        it('names an id that is not a number', function () {
            expect(fn () => ($this->readRows)("seven,Ada Example,Legislative Assembly,,,,,,\n"))->toThrow(RuntimeException::class, "'seven' is not an nsw id");
        });

        it('refuses two rows for one chamber', function () {
            expect(fn () => ($this->readRows)("7,Ada Example,Legislative Assembly,,,,,,\n7,Ada Example,Legislative Assembly,,,,,,\n"))->toThrow(RuntimeException::class, 'more than one row for the Legislative Assembly');
        });

        it('names a name that is not the person\'s', function () {
            expect(fn () => ($this->readRows)("7,Bo Sample,Legislative Assembly,,,,,,\n"))->toThrow(RuntimeException::class, "the name 'Bo Sample' is not nsw id 7's name in people.csv, 'Ada Example'");
        });

        it('ignores the case of a name', function () {
            expect(($this->readRows)("7,ADA EXAMPLE,Legislative Assembly,,,,,,\n"))->toHaveCount(1);
        });

        it('refuses a person listed twice', function () {
            ($this->write)(NSW_CSV_PEOPLE . "7,Ms,Ada,Example\n");

            expect($this->read)->toThrow(RuntimeException::class, 'nsw id 7 is listed twice');
        });

        it('names a column that is missing', function () {
            ($this->write)("nsw id,title\n7,Ms\n");

            expect($this->read)->toThrow(RuntimeException::class, 'people.csv needs the columns');
        });

        it('names a file that is missing', function () {
            expect(fn () => (new NswMembersCsv())->read($this->directory . '/nowhere'))->toThrow(RuntimeException::class, "Can't read");
        });
    });
});
