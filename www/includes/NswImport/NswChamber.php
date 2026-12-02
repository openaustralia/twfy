<?php

namespace OpenAustralia\TWFY\NswImport;

/**
 * The two chambers of the NSW Parliament, with the numbers and names twfy stores them under.
 *
 * The values are hansard.major numbers. The member.house numbers are 3 and 4, kept out of the House enum for now so
 * state members stay out of the federal member pages.
 */
enum NswChamber: int {

    case LegislativeAssembly = 201;
    case LegislativeCouncil = 202;

    /**
     * The chamber the NSW API calls this name.
     */
    public static function fromName(string $name): self {
        return match ($name) {
            'Legislative Assembly' => self::LegislativeAssembly,
            'Legislative Council' => self::LegislativeCouncil,
            default => throw new \InvalidArgumentException("Unknown NSW chamber '$name'"),
        };
    }

    /**
     * The member.house value for members of this chamber.
     */
    public function house(): int {
        return match ($this) {
            self::LegislativeAssembly => 3,
            self::LegislativeCouncil => 4,
        };
    }

    /**
     * The start of this chamber's gids.
     */
    public function gidPrefix(): string {
        return match ($this) {
            self::LegislativeAssembly => 'uk.org.publicwhip/nswla/',
            self::LegislativeCouncil => 'uk.org.publicwhip/nswlc/',
        };
    }

    /**
     * The chamber as it appears in an address, such as "assembly".
     */
    public function slug(): string {
        return match ($this) {
            self::LegislativeAssembly => 'assembly',
            self::LegislativeCouncil => 'council',
        };
    }

    /**
     * Every chamber's slug.
     *
     * @return list<string>
     *   The slugs.
     */
    public static function slugs(): array {
        return array_map(fn (self $chamber): string => $chamber->slug(), self::cases());
    }

    /**
     * The chamber with a slug.
     */
    public static function fromSlug(string $slug): self {
        foreach (self::cases() as $chamber) {
            if ($chamber->slug() === $slug) {
                return $chamber;
            }
        }
        throw new \InvalidArgumentException("Unknown NSW chamber '$slug'");
    }

    /**
     * The chamber's name.
     */
    public function title(): string {
        return match ($this) {
            self::LegislativeAssembly => 'Legislative Assembly',
            self::LegislativeCouncil => 'Legislative Council',
        };
    }

}
