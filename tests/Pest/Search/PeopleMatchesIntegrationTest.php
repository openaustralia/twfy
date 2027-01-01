<?php

/**
 * @file
 * PeopleMatches::for(), which finds the people a search names. Uses fictional members.
 */

require_once __DIR__.'/../../bootstrap.php';
require_once __DIR__.'/../Support/MemberFixtures.php';

use OpenAustralia\TWFY\Search\PeopleMatches;

uses(TransactionalTestCase::class);

beforeEach(function () {
    MemberFixtures::term(97711, ['first_name' => 'Quillon', 'last_name' => 'Zedder-Yarrow']);
    MemberFixtures::term(97712, ['first_name' => 'Quenby', 'last_name' => "O'Zedd"]);
    MemberFixtures::term(97713, ['first_name' => 'Zara-Quin', 'last_name' => 'Testerly']);
});

describe('PeopleMatches::for()', function () {
    it('finds a name', function (string $words, array $people) {
        expect(PeopleMatches::for($words, false)->pluck('person_id')->all())->toBe($people);
    })->with([
        'with a hyphen' => ['Zedder-Yarrow', [97711]],
        'with a first name and a hyphen' => ['Quillon Zedder-Yarrow', [97711]],
        'with the last name first' => ['Zedder-Yarrow, Quillon', [97711]],
        'with a space for the hyphen' => ['Quillon Zedder Yarrow', [97711]],
        'by half of it' => ['yarrow', [97711]],
        'with an apostrophe' => ["O'Zedd", [97712]],
        'with a curly apostrophe' => ["Quenby O\u{2019}Zedd", [97712]],
        'with a hyphenated first name' => ['Zara-Quin Testerly', [97713]],
        'in quotes' => ['"Quillon Zedder-Yarrow"', [97711]],
    ]);

    it('finds nobody', function (string $words) {
        expect(PeopleMatches::for($words, false))->toBeEmpty();
    })->with([
        'without a letter' => ["2026-27 - % _ '"],
        'with a wildcard for a name' => ['Zedd%Yarrow'],
        'with text that is not UTF-8' => ["Zedder\xffYarrow"],
    ]);
});
