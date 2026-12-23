<?php

namespace OpenAustralia\TWFY\Parliament;

use Illuminate\Support\Collection;
use OpenAustralia\TWFY\Enums\House;
use OpenAustralia\TWFY\Enums\State;
use OpenAustralia\TWFY\Features\UserFeatures;
use OpenAustralia\TWFY\Models\Member;

/**
 * Someone who has sat in parliament, federal or state, made of their rows in the member table, one for each term.
 */
final class Person {

    /**
     * Holds a person's terms. Use find().
     *
     * @param int $id
     *   The person id.
     * @param \Illuminate\Support\Collection<int, Member> $terms
     *   Latest ending first, and the Senate first when two end together.
     */
    private function __construct(public readonly int $id, public readonly Collection $terms) {
    }

    /**
     * The person with this id, if they have sat in any house.
     */
    public static function find(int $id): ?self {
        return self::findMany([$id])->get($id);
    }

    /**
     * The person with every term the visitor may see: those in a state parliament only while the State parliaments
     * feature is on for them, so a federal page never shows state history that its own links and pages hide.
     *
     * @param int $id
     *   The person id.
     */
    public static function findVisible(int $id): ?self {
        $whole = self::find($id);
        if ($whole === null || UserFeatures::enabledForCurrentUser(UserFeatures::STATE_PARLIAMENTS)) {
            return $whole;
        }

        return $whole->inParliament(null);
    }

    /**
     * The people with these ids who have sat in any house, found in one query.
     *
     * @param iterable<int> $ids
     *   The person ids.
     *
     * @return \Illuminate\Support\Collection<int, self>
     *   The people keyed by person id. Anyone who has never sat is left out.
     */
    public static function findMany(iterable $ids): Collection {
        $terms = Member::query()
          ->whereIn('person_id', collect($ids)->unique()->values()->all())
          ->orderByDesc('left_house')
          ->orderByDesc('house')
          ->get();

        return $terms->groupBy('person_id')
          ->map(fn (Collection $own, int|string $id): self => new self((int) $id, $own->values()->toBase()))
          ->toBase();
    }

    /**
     * The people of a name who have sat in a house, each as their latest matching term.
     *
     * @param \OpenAustralia\TWFY\Enums\House $house
     *   The house.
     * @param string $name
     *   The first and last names, separated by a space.
     * @param string|null $constituency
     *   Only those who sat for this electorate or state.
     *
     * @return \Illuminate\Support\Collection<int, Member>
     *   One term for each person, the latest to leave first.
     */
    public static function termsNamed(House $house, string $name, ?string $constituency = null): Collection {
        return Member::query()
          ->inHouse($house)
          ->named($name)
          ->when($constituency, fn ($query) => $query->where('constituency', $constituency))
          ->orderByDesc('left_house')
          ->get()
          ->unique('person_id')
          ->values()
          ->toBase();
    }

    /**
     * The person as seen from one parliament, with only their terms there, so a page for that parliament heads their
     * profile with its latest term and counts only its speeches. Someone who has sat in several parliaments is one
     * person here, with a view for each.
     *
     * @param \OpenAustralia\TWFY\Enums\State|null $state
     *   The state, or null for the Australian Parliament.
     *
     * @return self|null
     *   Null when they have never sat there.
     */
    public function inParliament(?State $state): ?self {
        // A house this code doesn't know, loaded by another branch's importer, belongs to no parliament here.
        $terms = $this->terms->filter(function (Member $term) use ($state): bool {
            $house = Houses::tryFor($term->house);
            return $house !== null && $house->state() === $state;
        })->values();

        return $terms->isEmpty() ? null : new self($this->id, $terms);
    }

    /**
     * Their latest term, which heads their profile.
     */
    public function latest(): Member {
        return $this->terms->first();
    }

    /**
     * The houses they have sat in, the one they left last first.
     *
     * @return list<\OpenAustralia\TWFY\Parliament\MemberHouse>
     *   Each house once.
     */
    public function houses(): array {
        return $this->terms->pluck('house')->unique()->map(fn (int $house): MemberHouse => Houses::for($house))->values()->all();
    }

    /**
     * Their latest term in a house.
     */
    public function latestTerm(MemberHouse $house): ?Member {
        return $this->terms->firstWhere('house', $house->number());
    }

    /**
     * Their earliest term in a house.
     */
    public function firstTerm(MemberHouse $house): ?Member {
        return $this->terms->where('house', $house->number())->sortBy('entered_house')->first();
    }

    /**
     * Whether they sit in a house now.
     */
    public function sitsIn(MemberHouse $house): bool {
        return $this->latestTerm($house)?->isSitting() ?? false;
    }

}
