<?php

/**
 * @file
 * The timelines and party change notice on a profile. Uses fictional members.
 */

require_once __DIR__.'/../bootstrap.php';
require_once __DIR__.'/Support/MemberFixtures.php';
require_once __DIR__.'/../../www/includes/utility.php';

use Illuminate\Support\Carbon;
use OpenAustralia\TWFY\Enums\House;
use OpenAustralia\TWFY\Models\Member;
use OpenAustralia\TWFY\Parliament\Person;
use OpenAustralia\TWFY\Parliament\ServiceHistory;

uses(TransactionalTestCase::class);

/**
 * Adds a term in the House for a fictional person.
 *
 * @param  int  $member
 *                       The member id.
 * @param  string  $entered
 *                           When it started.
 * @param  array<string, int|string>  $overrides
 *                                                Columns to change.
 */
function history_term(int $member, string $entered, array $overrides = []): Member
{
    return MemberFixtures::term($member, $overrides + ['person_id' => 97601, 'entered_house' => $entered]);
}

/**
 * Adds a term that ended with a move to another party.
 */
function history_left_party(int $member, string $party, string $entered, string $left): Member
{
    return history_term($member, $entered, ['party' => $party, 'left_house' => $left, 'left_reason' => 'changed_party']);
}

/**
 * The fictional person's history.
 */
function history(): ServiceHistory
{
    return new ServiceHistory(Person::find(97601));
}

beforeEach(function () {
    Carbon::setTestNow('2026-07-01');
});

afterEach(function () {
    Carbon::setTestNow();
});

describe('ServiceHistory::partyNotice()', function () {
    describe('with one party', function () {
        it('says nothing', function () {
            history_term(97601, '2022-05-21');

            expect(history()->partyNotice())->toBeNull();
        });
    });

    describe('with a change', function () {
        it('names the date and old party', function () {
            history_left_party(97601, 'Old Party', '2019-05-18', '2023-02-01');
            history_term(97602, '2023-02-01', ['party' => 'New Party']);

            expect(history()->partyNotice())->toBe('on 1 Feb 2023, from Old Party.');
        });
    });

    describe('with a break after the change', function () {
        it('dates it when the old party ended', function () {
            history_left_party(97601, 'Old Party', '2016-07-02', '2018-04-10');
            history_term(97602, '2018-07-28', ['party' => 'New Party']);

            expect(history()->partyNotice())->toBe('on 10 Apr 2018, from Old Party.');
        });
    });

    describe('with a move to Independent', function () {
        it('says they now sit as one', function () {
            history_left_party(97601, 'Old Party', '2019-05-18', '2023-02-01');
            history_term(97602, '2023-02-01', ['party' => 'Independent']);

            expect(history()->partyNotice())->toBe('on 1 Feb 2023: left the Old Party and now sits as an Independent.');
        });
    });

    describe('with two changes', function () {
        it('tells the latest first', function () {
            history_left_party(97601, 'Old Party', '2019-05-18', '2023-02-01');
            history_left_party(97602, 'Independent', '2023-02-01', '2023-03-01');
            history_term(97603, '2023-03-01', ['party' => 'New Party']);

            expect(history()->partyNotice())->toBe('on 1 Mar 2023, from Independent. Left the Old Party on 1 Feb 2023.');
        });
    });

    describe('with a presiding officer', function () {
        it('is not a change of party', function () {
            history_left_party(97601, 'Old Party', '2019-05-18', '2022-07-26');
            history_term(97602, '2022-07-26', ['party' => 'SPK']);

            expect(history()->partyNotice())->toBeNull();
        });
    });
});

describe('ServiceHistory::parties()', function () {
    describe('with terms in one party', function () {
        it('joins them', function () {
            history_term(97601, '2019-05-18', ['left_house' => '2022-05-21', 'left_reason' => 'general_election_standing']);
            history_term(97602, '2022-05-21');

            expect(array_column(history()->parties(), 'dates'))->toBe(['18 May 2019 to present (7 years)']);
        });
    });

    describe('with a break between parties', function () {
        it('shows time outside parliament', function () {
            history_term(97601, '2016-07-02', ['party' => 'Old Party', 'left_house' => '2019-04-11', 'left_reason' => 'resigned']);
            history_term(97602, '2022-05-21');

            expect(array_column(history()->parties(), 'name'))->toBe(['Old Party', 'Not in Parliament', 'Example Party']);
        });
    });

    describe('with a presiding officer', function () {
        it('keeps their party', function () {
            history_left_party(97601, 'Old Party', '2019-05-18', '2022-07-26');
            history_term(97602, '2022-07-26', ['party' => 'SPK']);

            expect(array_column(history()->parties(), 'name'))->toBe(['Old Party']);
        });
    });

    describe('with a start that is not known', function () {
        it('says it is unconfirmed and measures nothing from it', function () {
            history_left_party(97601, 'Old Party', '1000-01-01', '2023-02-01');
            history_term(97602, '2023-02-01', ['party' => 'New Party']);

            expect(array_column(history()->parties(), 'dates'))->toBe(['Unconfirmed to 1 Feb 2023', '1 Feb 2023 to present (3 years)']);
        });
    });
});

describe('ServiceHistory::seats()', function () {
    describe('with a start that is not known', function () {
        it('says it is unconfirmed and measures nothing from it', function () {
            history_term(97601, '1000-01-01');

            expect(array_column(history()->seats(), 'dates'))->toBe(['Unconfirmed to present']);
        });
    });

    describe('with a sitting member', function () {
        beforeEach(function () {
            history_term(97601, '2022-05-21');
        });

        it('leaves out the parliament for one parliament', function () {
            expect(history()->seats()[0]['parliament'])->toBeNull();
        });

        it('marks the seat current', function () {
            expect(history()->seats()[0]['current'])->toBeTrue();
        });

        it('says how they entered', function () {
            expect(history()->seats()[0]['detail'])->toBe('House of Representatives. Entered at a federal election.');
        });
    });

    describe('with a seat they left', function () {
        it('says how it started and ended', function () {
            history_term(97601, '2019-05-18', ['entered_reason' => 'by_election', 'left_house' => '2021-06-01', 'left_reason' => 'resigned']);

            expect(history()->seats()[0]['detail'])->toBe('House of Representatives. Entered at a by-election; resigned.');
        });
    });

    describe('with a seat that ended at a dissolution', function () {
        it('says the house was dissolved', function () {
            history_term(97601, '2019-05-18', ['left_house' => '2022-04-11', 'left_reason' => 'dissolution']);

            expect(history()->seats()[0]['detail'])->toBe('House of Representatives. Entered at a federal election; house dissolved for an election.');
        });
    });

    describe('with a few days between terms', function () {
        it('reads them as one', function () {
            history_term(97601, '2019-05-18', ['left_house' => '2022-05-14']);
            history_term(97602, '2022-05-21');

            expect(history()->seats())->toHaveCount(1);
        });
    });

    describe('with longer between terms', function () {
        it('shows the break', function () {
            history_term(97601, '2019-05-18', ['left_house' => '2021-05-21', 'left_reason' => 'resigned']);
            history_term(97602, '2022-05-21');

            expect(history()->seats()[1])
                ->toMatchArray(['name' => 'Not in Parliament', 'dates' => '21 May 2021 to 21 May 2022 (1 year)', 'gap' => true]);
        });
    });

    describe('with a move to the other house', function () {
        it('lists both seats', function () {
            history_term(97601, '2019-07-01', ['house' => 2, 'constituency' => 'Tasmania', 'left_house' => '2022-05-14', 'left_reason' => 'resigned']);
            history_term(97602, '2022-05-21');

            expect(array_column(history()->seats(), 'house'))->toBe([House::Senate, House::Representatives]);
        });

        it('names a Senate seat "Senator for"', function () {
            history_term(97601, '2019-07-01', ['house' => 2, 'constituency' => 'Tasmania', 'left_house' => '2022-05-14', 'left_reason' => 'resigned']);
            history_term(97602, '2022-05-21');

            expect(history()->seats()[0]['name'])->toBe('Senator for Tasmania');
        });
    });

    describe('with a start known to the year', function () {
        it('gives only the year', function () {
            history_term(97601, '1990-01-01', ['house' => 2, 'left_house' => '1990-03-01']);

            expect(history()->seats()[0]['dates'])->toBe('1990 to 1 Mar 1990');
        });
    });
});

describe('ServiceHistory across parliaments', function () {
    beforeEach(function () {
        history_term(97601, '2007-03-24', ['house' => 3, 'constituency' => 'Testville', 'left_house' => '2019-03-23', 'left_reason' => 'retired', 'entered_reason' => 'general_election']);
        history_term(97602, '2019-05-18', ['entered_reason' => 'general_election']);
    });

    it('lists the seat in each parliament', function () {
        expect(array_column(history()->seats(), 'name'))->toBe(['Testville', 'Not in Parliament', 'Test Ville']);
    });

    it('says a state term began at a state election', function () {
        expect(history()->seats()[0]['detail'])->toContain('Entered at a state election');
    });

    it('says a federal term began at a federal election', function () {
        expect(history()->seats()[2]['detail'])->toContain('Entered at a federal election');
    });

    it('names the state house for a state seat', function () {
        expect(history()->seats()[0]['detail'])->toStartWith('New South Wales Legislative Assembly.');
    });

    it('shows one party across parliaments once', function () {
        expect(array_column(history()->parties(), 'name'))->toBe(['Example Party']);
    });

    it('names each seat\'s parliament', function () {
        expect(array_column(history()->seats(), 'parliament'))->toBe(['New South Wales', null, 'Federal']);
    });

    it('links each seat to its profile', function () {
        expect(array_column(history()->seats(), 'url'))->toBe([Member::find(97601)->profile_url, null, Member::find(97602)->profile_url]);
    });

    it('gives each seat its flag', function () {
        expect(array_column(history()->seats(), 'flag'))->toBe(['/images/flags/au-nsw.svg', null, '/images/flags/au.svg']);
    });
});

describe('ServiceHistory::seats() for a seat with no electorate', function () {
    beforeEach(function () {
        history_term(97601, '1995-03-25', ['house' => 4, 'constituency' => '', 'left_house' => '2003-02-28', 'entered_reason' => 'general_election']);
    });

    it('names the seat for its house', function () {
        expect(history()->seats()[0]['name'])->toBe('New South Wales Legislative Council');
    });

    it('does not repeat the house in the detail', function () {
        expect(history()->seats()[0]['detail'])->toBe('Entered at a state election.');
    });
});
