<?php

namespace OpenAustralia\TWFY\Debates;

use Illuminate\Support\Carbon;
use OpenAustralia\TWFY\Models\Hansard;
use OpenAustralia\TWFY\Parliament\StateChamber;

/**
 * One house of a parliament, as a week of its debates shows it.
 */
final readonly class DebatesHouse {

    /**
     * Describes the house.
     *
     * @param string $key
     *   The house's part of the address, such as "assembly", which the house filter uses.
     * @param string $name
     *   Its full name, such as "Legislative Assembly".
     * @param string $short
     *   Its short name, such as "Assembly".
     * @param bool $upper
     *   Whether it is the upper house.
     * @param int $major
     *   The hansard.major its debates are stored under.
     * @param \Closure(\Illuminate\Support\Carbon): string $dayUrl
     *   The address of its sitting day page.
     * @param \Closure(\Illuminate\Support\Carbon, \OpenAustralia\TWFY\Models\Hansard): string $proceedingUrl
     *   The address of a proceeding, from its day and its heading.
     */
    public function __construct(
      public string $key,
      public string $name,
      public string $short,
      public bool $upper,
      public int $major,
      private \Closure $dayUrl,
      private \Closure $proceedingUrl,
    ) {
    }

    /**
     * A state parliament's chamber.
     */
    public static function forChamber(StateChamber $chamber): self {
        $dayUrl = fn (Carbon $date): string => route('states.show', [$chamber->state()->value, $chamber->slug(), $date->toDateString()], false);

        return new self(
          $chamber->slug(),
          $chamber->apiName(),
          ucfirst((string) last(explode(' ', $chamber->apiName()))),
          $chamber->isUpperHouse(),
          $chamber->major(),
          $dayUrl,
          fn (Carbon $date, Hansard $heading): string => $dayUrl($date) . '#proceeding-' . $heading->epobject_id,
        );
    }

    /**
     * The two houses of the federal Parliament, the House of Representatives first.
     *
     * @return list<self>
     *   The houses.
     */
    public static function federal(): array {
        return [
            self::federalHouse('representatives', 'House of Representatives', 'Representatives', false, 1, '/debates/'),
            self::federalHouse('senate', 'Senate', 'Senate', true, 101, '/senate/'),
        ];
    }

    /**
     * A house of the federal Parliament, whose days and debates are the legacy pages under a path.
     */
    private static function federalHouse(string $key, string $name, string $short, bool $upper, int $major, string $path): self {
        return new self(
          $key,
          $name,
          $short,
          $upper,
          $major,
          fn (Carbon $date): string => $path . '?d=' . $date->toDateString(),
          fn (Carbon $date, Hansard $heading): string => $path . '?id=' . substr($heading->gid, strrpos($heading->gid, '/') + 1),
        );
    }

    /**
     * The address of the house's sitting day page.
     */
    public function dayUrl(Carbon $date): string {
        return ($this->dayUrl)($date);
    }

    /**
     * The address of one of the house's proceedings.
     *
     * @param \Illuminate\Support\Carbon $date
     *   The day it was on.
     * @param \OpenAustralia\TWFY\Models\Hansard $heading
     *   Its heading.
     */
    public function proceedingUrl(Carbon $date, Hansard $heading): string {
        return ($this->proceedingUrl)($date, $heading);
    }

}
