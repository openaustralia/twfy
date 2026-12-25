<?php

/**
 * @file
 * UseByPerson::count(), which counts a search's matches by person. Uses made-up members and speeches.
 */

require_once __DIR__ . '/../../../bootstrap.php';
require_once __DIR__ . '/../../Support/MemberFixtures.php';
require_once __DIR__ . '/../../../../www/includes/easyparliament/searchengine.php';

use OpenAustralia\TWFY\Models\Hansard;
use OpenAustralia\TWFY\Search\UseByPerson;

uses(TransactionalTestCase::class);

/**
 * Saves a speech by a member on a day, and returns its gid.
 */
function use_by_person_spec_speech(int $speaker, string $date, int $n): string {
    $gid = "uk.org.publicwhip/debate/$date.9$n.1";
    Hansard::create([
        'epobject_id' => 990000 + $n,
        'gid' => $gid,
        'htype' => 12,
        'speaker_id' => $speaker,
        'major' => 1,
        'minor' => 0,
        'section_id' => 0,
        'subsection_id' => 0,
        'hpos' => $n,
        'hdate' => $date,
        'htime' => '10:05:00',
        'source_url' => '',
        'proof' => false,
    ]);
    return $gid;
}

/**
 * A search engine that answers with the gids given, without Xapian.
 */
function use_by_person_spec_engine(array $gids): \SEARCHENGINE {
    return new class ($gids) extends \SEARCHENGINE {

        public ?int $asked = null;

        public function __construct(private array $matches) {
            parent::__construct('');
        }

        public function run_count() {
            return count($this->matches);
        }

        public function run_search($first_result, $results_per_page, $sort_order = 'relevance') {
            $this->asked = $results_per_page;
        }

        public function get_gids() {
            return $this->matches;
        }

    };
}

describe('UseByPerson::find()', function () {
    describe('with matches', function () {
        beforeEach(function () {
            MemberFixtures::term(97803, ['person_id' => 97901, 'last_name' => 'Quieter']);
            $this->engine = use_by_person_spec_engine([use_by_person_spec_speech(97803, '2035-01-01', 4)]);
            $this->found = UseByPerson::find($this->engine);
        });

        it('counts the matches by person', function () {
            expect($this->found->people->first()['speeches'])->toBe(1);
        });

        it('asks for up to the limit', function () {
            expect($this->engine->asked)->toBe(UseByPerson::limit());
        });
    });

    describe('without matches', function () {
        beforeEach(function () {
            $this->engine = use_by_person_spec_engine([]);
            $this->found = UseByPerson::find($this->engine);
        });

        it('lists nobody', function () {
            expect($this->found->people)->toBeEmpty();
        });

        it('runs no search', function () {
            expect($this->engine->asked)->toBeNull();
        });
    });
});

describe('UseByPerson::count()', function () {
    beforeEach(function () {
        MemberFixtures::term(97801, ['person_id' => 97900, 'last_name' => 'Earlyterm', 'left_house' => '2033-06-30']);
        MemberFixtures::term(97802, ['person_id' => 97900, 'last_name' => 'Laterterm']);
        MemberFixtures::term(97803, ['person_id' => 97901, 'last_name' => 'Quieter']);
        $this->gids = [
            use_by_person_spec_speech(97801, '2032-02-01', 1),
            use_by_person_spec_speech(97802, '2036-03-04', 2),
            use_by_person_spec_speech(97802, '2036-03-05', 3),
            use_by_person_spec_speech(97803, '2035-01-01', 4),
            use_by_person_spec_speech(0, '2035-01-01', 5),
        ];
        $this->count = UseByPerson::count($this->gids);
    });

    it('lists the busiest person first', function () {
        expect($this->count->people->first()['member']->person_id)->toBe(97900);
    });

    it('adds up every term of a person', function () {
        expect($this->count->people->first()['speeches'])->toBe(3);
    });

    it('shows a person by their latest term', function () {
        expect($this->count->people->first()['member']->last_name)->toBe('Laterterm');
    });

    it('starts at their first speech', function () {
        expect($this->count->people->first()['first']->toDateString())->toBe('2032-02-01');
    });

    it('ends at their last speech', function () {
        expect($this->count->people->first()['last']->toDateString())->toBe('2036-03-05');
    });

    it('counts speeches with no speaker apart', function () {
        expect($this->count->unattributed)->toBe(1);
    });

    it('lists each person once', function () {
        expect($this->count->people)->toHaveCount(2);
    });

    it('is under the limit', function () {
        expect($this->count->limitReached)->toBeFalse();
    });

    describe('without matches', function () {
        it('lists nobody', function () {
            expect(UseByPerson::count([])->people)->toBeEmpty();
        });
    });
});
