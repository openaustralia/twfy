<?php

namespace OpenAustralia\TWFY\Debates;

use Illuminate\Support\Carbon;
use OpenAustralia\TWFY\Enums\House;
use OpenAustralia\TWFY\Enums\State;
use OpenAustralia\TWFY\Parliament\StateChamber;

/**
 * One house of a parliament, federal or state, as the pages of its debates show it.
 */
final readonly class DebatesHouse
{
    /**
     * Describes the house. Use forChamber() or forFederal().
     *
     * @param  House|StateChamber  $house
     *                                     The house its members sit in.
     * @param  string  $key
     *                       The house's part of the address, such as "assembly", which the house filter uses.
     * @param  string  $name
     *                        Its name within its parliament, such as "Legislative Assembly".
     * @param  string  $short
     *                         Its short name, such as "Assembly".
     * @param  bool  $upper
     *                       Whether it is the upper house.
     * @param  int  $major
     *                      The hansard.major its debates are stored under.
     * @param  string  $gidPrefix
     *                             What every gid of its debates starts with.
     */
    private function __construct(
        public House|StateChamber $house,
        public string $key,
        public string $name,
        public string $short,
        public bool $upper,
        public int $major,
        public string $gidPrefix,
    ) {}

    /**
     * A state parliament's chamber.
     */
    public static function forChamber(StateChamber $chamber): self
    {
        return new self(
            $chamber,
            $chamber->slug(),
            $chamber->apiName(),
            ucfirst((string) last(explode(' ', $chamber->apiName()))),
            $chamber->isUpperHouse(),
            $chamber->major(),
            $chamber->gidPrefix(),
        );
    }

    /**
     * A house of the federal Parliament.
     */
    public static function forFederal(House $house): self
    {
        return new self(
            $house,
            $house->hansardKey(),
            $house->title(),
            $house === House::Senate ? 'Senate' : 'Representatives',
            $house === House::Senate,
            $house->debatesMajor(),
            $house->gidPrefix(),
        );
    }

    /**
     * The two houses of the federal Parliament, the House of Representatives first.
     *
     * @return list<self>
     *                    The houses.
     */
    public static function federal(): array
    {
        return array_map(self::forFederal(...), House::cases());
    }

    /**
     * The state the house belongs to, or null for a federal one.
     */
    public function state(): ?State
    {
        return $this->house->state();
    }

    /**
     * Its full name, such as "Victorian Legislative Assembly" or "Senate".
     */
    public function title(): string
    {
        return $this->house->title();
    }

    /**
     * The address of its sitting day page.
     */
    public function dayUrl(Carbon $date): string
    {
        return $this->house instanceof House ? $this->house->dayUrl($date) : $this->stateUrl(['d' => $date->toDateString()]);
    }

    /**
     * The address of a proceeding, topic or speech, from the end of its gid, such as "2026-10-29.3.1".
     */
    public function itemUrl(string $id): string
    {
        return $this->house instanceof House ? $this->house->debateUrl($id) : $this->stateUrl(['id' => $id]);
    }

    /**
     * The address of its year of sitting days, or of the latest year with one.
     */
    public function yearUrl(?int $year = null): string
    {
        return route('hansard', array_filter(['state' => $this->state()?->value, 'house' => $this->key, 'year' => $year]), false);
    }

    /**
     * An address on the debate pages, naming the state and house, as an id alone can belong to several.
     *
     * @param  array<string, string>  $query
     *                                        What to show.
     */
    private function stateUrl(array $query): string
    {
        return '/debates/?'.http_build_query(['state' => $this->state()->value, 'house' => $this->key] + $query);
    }
}
