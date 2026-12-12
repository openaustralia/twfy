<?php

namespace OpenAustralia\TWFY\NswImport;

use OpenAustralia\TWFY\Enums\State;
use OpenAustralia\TWFY\Models\Member;
use OpenAustralia\TWFY\Parliament\StateChamber;

/**
 * The two chambers of the NSW Parliament, with the numbers and names twfy stores them under.
 *
 * The values are hansard.major numbers. The member.house numbers are 3 and 4, kept out of the House enum for now so
 * state members stay out of the federal member pages.
 */
enum NswChamber: int implements StateChamber {

    case LegislativeAssembly = 201;
    case LegislativeCouncil = 202;

    /**
     * The chamber the NSW API calls this name.
     */
    public static function fromName(string $name): self {
        return self::firstWhere(fn (self $chamber): bool => $chamber->apiName() === $name, $name);
    }

    /**
     * The chamber whose members are stored under a member.house number, or null for any other house.
     */
    public static function fromHouse(int $house): ?self {
        return collect(self::cases())->first(fn (self $chamber): bool => $chamber->house() === $house);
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
     * The member.house number its members are stored under.
     */
    public function number(): int {
        return $this->house();
    }

    /**
     * What a member of this chamber is called.
     */
    public function memberTitle(): string {
        return 'Member';
    }

    /**
     * {@inheritdoc}
     */
    public function styleName(string $name): string {
        return $name;
    }

    /**
     * {@inheritdoc}
     */
    public function officeTitle(): string {
        return 'Member';
    }

    /**
     * {@inheritdoc}
     */
    public function hasAlerts(): bool {
        return false;
    }

    /**
     * {@inheritdoc}
     */
    public function state(): ?State {
        return State::NewSouthWales;
    }

    /**
     * {@inheritdoc}
     */
    public function profileUrl(Member $member): string {
        return route('states.member', ['parliament' => State::NewSouthWales->value, 'stateMember' => NswMembers::nswIdOfMember($member->member_id)], false);
    }

    /**
     * {@inheritdoc}
     */
    public function major(): int {
        return $this->value;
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
     * The chamber with a slug, or null when there is none.
     */
    public static function tryFromSlug(string $slug): ?self {
        return collect(self::cases())->first(fn (self $chamber): bool => $chamber->slug() === $slug);
    }

    /**
     * The first chamber that passes a test.
     *
     * @param \Closure(self): bool $matches
     *   The test.
     * @param string $given
     *   What the caller looked the chamber up by, for the message when none match.
     */
    private static function firstWhere(\Closure $matches, string $given): self {
        return collect(self::cases())->first($matches) ?? throw new \InvalidArgumentException("Unknown NSW chamber '$given'");
    }

    /**
     * The chamber's name with its state, such as "New South Wales Legislative Assembly", for anywhere it stands alone.
     */
    public function title(): string {
        return 'New South Wales ' . $this->apiName();
    }

    /**
     * The chamber's name on its own, as the NSW Parliament's API and files give it.
     */
    public function apiName(): string {
        return match ($this) {
            self::LegislativeAssembly => 'Legislative Assembly',
            self::LegislativeCouncil => 'Legislative Council',
        };
    }

    /**
     * {@inheritdoc}
     */
    public function isUpperHouse(): bool {
        return $this === self::LegislativeCouncil;
    }

}
