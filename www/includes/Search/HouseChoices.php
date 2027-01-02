<?php

namespace OpenAustralia\TWFY\Search;

use OpenAustralia\TWFY\Debates\DebatesHouse;
use OpenAustralia\TWFY\Enums\State;
use OpenAustralia\TWFY\Models\Member;
use OpenAustralia\TWFY\Parliament\Houses;
use OpenAustralia\TWFY\Parliament\StateChamber;

/**
 * The parliaments and houses a search can be narrowed to: the federal Parliament, then each loaded state's.
 *
 * A choice is a parliament's key, such as "nsw", for all its houses, or a house's, such as "nsw-council".
 */
final readonly class HouseChoices
{
    /**
     * The parliaments offered, each with its houses.
     *
     * @param  list<array{key: string, name: string, short: string, flag: string|null, houses: list<array{key: string, house: DebatesHouse}>}>  $parliaments
     *                                                                                                                                                        The parliaments.
     */
    private function __construct(public array $parliaments) {}

    /**
     * The choices: the federal Parliament, and the loaded states' parliaments in alphabetical order when $states.
     */
    public static function offered(bool $states): self
    {
        $parliaments = [self::parliament(SearchableHouses::FEDERAL, 'Federal Parliament', 'Federal', null, DebatesHouse::federal())];
        if ($states) {
            $loaded = array_filter(State::cases(), fn (State $state): bool => $state->hasDebates());
            usort($loaded, fn (State $a, State $b): int => strcmp($a->abbreviation(), $b->abbreviation()));
            foreach ($loaded as $state) {
                $parliaments[] = self::parliament($state->value, $state->parliamentName(), $state->abbreviation(), $state->flagUrl(), array_map(DebatesHouse::forChamber(...), $state->chambers()));
            }
        }

        return new self($parliaments);
    }

    /**
     * The houses to search for the choices made: every house offered when none were made.
     *
     * @param  list<string>  $chosen
     *                                Parliament and house keys. Ones not offered are ignored.
     * @return list<int>
     *                   The houses' hansard.major numbers.
     */
    public function majors(array $chosen): array
    {
        $majors = [];
        foreach ($this->parliaments as $parliament) {
            foreach ($parliament['houses'] as $house) {
                if ($chosen === [] || in_array($parliament['key'], $chosen, true) || in_array($house['key'], $chosen, true)) {
                    $majors[] = $house['house']->major;
                }
            }
        }

        return $majors;
    }

    /**
     * The choices made that were offered.
     *
     * @param  list<string>  $chosen
     *                                Parliament and house keys.
     * @return list<string>
     *                      The keys offered, in the order given.
     */
    public function known(array $chosen): array
    {
        $keys = [];
        foreach ($this->parliaments as $parliament) {
            $keys[] = $parliament['key'];
            foreach ($parliament['houses'] as $house) {
                $keys[] = $house['key'];
            }
        }

        return array_values(array_intersect($chosen, $keys));
    }

    /**
     * The houses offered that a person has sat in.
     *
     * @return list<string>
     *                      The houses' keys.
     */
    public function satIn(int $personId): array
    {
        $majors = [];
        foreach (Member::query()->where('person_id', $personId)->distinct()->pluck('house') as $number) {
            $house = Houses::tryFor((int) $number);
            $majors[] = $house instanceof StateChamber ? $house->major() : $house?->debatesMajor();
        }

        return collect($this->parliaments)
            ->flatMap(fn (array $parliament): array => $parliament['houses'])
            ->filter(fn (array $house): bool => in_array($house['house']->major, $majors, true))
            ->pluck('key')
            ->all();
    }

    /**
     * The house whose debates are stored under a hansard.major number, if it is offered.
     */
    public function house(int $major): ?DebatesHouse
    {
        foreach ($this->parliaments as $parliament) {
            foreach ($parliament['houses'] as $house) {
                if ($house['house']->major === $major) {
                    return $house['house'];
                }
            }
        }

        return null;
    }

    /**
     * The parliament a house belongs to, if it is offered.
     *
     * @return array{key: string, name: string, short: string, flag: string|null, houses: list<array{key: string, house: DebatesHouse}>}|null
     *                                                                                                                                        The parliament.
     */
    public function parliamentOf(int $major): ?array
    {
        foreach ($this->parliaments as $parliament) {
            foreach ($parliament['houses'] as $house) {
                if ($house['house']->major === $major) {
                    return $parliament;
                }
            }
        }

        return null;
    }

    /**
     * One parliament, with a key for each house made from the parliament's.
     *
     * @param  list<DebatesHouse>  $houses
     *                                      Its houses.
     * @return array{key: string, name: string, short: string, flag: string|null, houses: list<array{key: string, house: DebatesHouse}>}
     *                                                                                                                                   The parliament.
     */
    private static function parliament(string $key, string $name, string $short, ?string $flag, array $houses): array
    {
        return [
            'key' => $key,
            'name' => $name,
            'short' => $short,
            'flag' => $flag,
            'houses' => array_map(fn (DebatesHouse $house): array => ['key' => $key.'-'.$house->key, 'house' => $house], $houses),
        ];
    }
}
