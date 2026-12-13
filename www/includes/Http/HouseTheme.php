<?php

namespace OpenAustralia\TWFY\Http;

use OpenAustralia\TWFY\Enums\House;
use OpenAustralia\TWFY\Enums\State;
use OpenAustralia\TWFY\Parliament\MemberHouse;

/**
 * The classes that colour a house's pages: burgundy for the Senate, green and teal for the House, and each state's
 * own colours for its parliament's pages.
 *
 * The class names are written whole, so Tailwind finds them.
 */
final class HouseTheme {

    /**
     * The gold photo frame several states share.
     */
    private const GOLD_PHOTO = 'border-amber-500 bg-amber-50';

    /**
     * Holds one house's classes. Use for().
     */
    private function __construct(
      public readonly string $hero,
      public readonly string $chip,
      public readonly string $photo,
      public readonly string $label,
      public readonly string $link,
      public readonly string $button,
      public readonly string $icon,
      public readonly string $outline,
      public readonly string $rule,
      public readonly string $tint,
    ) {
    }

    /**
     * A house's colours.
     */
    public static function for(MemberHouse $house): self {
        if ($state = $house->state()) {
            return self::forState($state);
        }

        return match ($house) {
            House::Representatives => new self(
                hero: 'bg-teal-900',
                chip: 'bg-green-700',
                photo: 'border-green-700 bg-teal-100',
                label: '!text-teal-200',
                link: '!text-teal-700',
                button: 'bg-teal-700 hover:bg-teal-800',
                icon: 'bg-teal-100 !text-teal-700',
                outline: 'border-teal-700 !text-teal-700',
                rule: 'border-teal-700',
                tint: 'bg-teal-100',
            ),
            House::Senate => new self(
                hero: 'bg-[#4a1424]',
                chip: 'bg-red-700',
                photo: 'border-red-700 bg-rose-100',
                label: '!text-rose-200',
                link: '!text-rose-900',
                button: 'bg-rose-900 hover:bg-rose-950',
                icon: 'bg-rose-100 !text-rose-900',
                outline: 'border-rose-900 !text-rose-900',
                rule: 'border-rose-900',
                tint: 'bg-rose-100',
            ),
        };
    }

    /**
     * A state parliament's colours: its official ones, kept dark enough for white text on the hero.
     *
     * The Australian Capital Territory and the Northern Territory have no colours chosen yet, so they get grey.
     */
    public static function forState(State $state): self {
        return match ($state) {
            State::NewSouthWales => new self(
                hero: 'bg-sky-800',
                chip: 'bg-[#002664]',
                photo: 'border-sky-500 bg-sky-100',
                label: '!text-sky-100',
                link: '!text-sky-800',
                button: 'bg-sky-800 hover:bg-sky-900',
                icon: 'bg-sky-100 !text-sky-800',
                outline: 'border-sky-800 !text-sky-800',
                rule: 'border-sky-500',
                tint: 'bg-sky-100',
            ),
            State::Victoria => new self(
                hero: 'bg-[#0a1f44]',
                chip: 'bg-slate-600',
                photo: 'border-slate-400 bg-slate-100',
                label: '!text-slate-300',
                link: '!text-[#0a1f44]',
                button: 'bg-[#0a1f44] hover:bg-[#071633]',
                icon: 'bg-slate-100 !text-[#0a1f44]',
                outline: 'border-[#0a1f44] !text-[#0a1f44]',
                rule: 'border-slate-400',
                tint: 'bg-slate-100',
            ),
            State::Queensland => new self(
                hero: 'bg-[#6b1230]',
                chip: 'bg-amber-800',
                photo: self::GOLD_PHOTO,
                label: '!text-amber-200',
                link: '!text-[#6b1230]',
                button: 'bg-[#6b1230] hover:bg-[#4f0d24]',
                icon: 'bg-amber-50 !text-[#6b1230]',
                outline: 'border-[#6b1230] !text-[#6b1230]',
                rule: 'border-amber-500',
                tint: 'bg-amber-50',
            ),
            State::SouthAustralia => new self(
                hero: 'bg-red-800',
                chip: 'bg-[#1b2a5e]',
                photo: self::GOLD_PHOTO,
                label: '!text-amber-200',
                link: '!text-red-800',
                button: 'bg-red-800 hover:bg-red-900',
                icon: 'bg-amber-50 !text-red-800',
                outline: 'border-red-800 !text-red-800',
                rule: 'border-amber-500',
                tint: 'bg-amber-50',
            ),
            State::Tasmania => new self(
                hero: 'bg-[#0b3d2e]',
                chip: 'bg-yellow-700',
                photo: 'border-yellow-500 bg-yellow-50',
                label: '!text-yellow-200',
                link: '!text-emerald-900',
                button: 'bg-emerald-900 hover:bg-emerald-950',
                icon: 'bg-yellow-50 !text-emerald-900',
                outline: 'border-emerald-900 !text-emerald-900',
                rule: 'border-yellow-500',
                tint: 'bg-yellow-50',
            ),
            State::WesternAustralia => new self(
                hero: 'bg-neutral-900',
                chip: 'bg-amber-700',
                photo: self::GOLD_PHOTO,
                label: '!text-amber-300',
                link: '!text-amber-800',
                button: 'bg-amber-700 hover:bg-amber-800',
                icon: 'bg-amber-50 !text-amber-800',
                outline: 'border-amber-800 !text-amber-800',
                rule: 'border-amber-500',
                tint: 'bg-amber-50',
            ),
            State::AustralianCapitalTerritory, State::NorthernTerritory => new self(
                hero: 'bg-slate-800',
                chip: 'bg-slate-600',
                photo: 'border-slate-400 bg-slate-100',
                label: '!text-slate-300',
                link: '!text-slate-800',
                button: 'bg-slate-800 hover:bg-slate-900',
                icon: 'bg-slate-100 !text-slate-800',
                outline: 'border-slate-800 !text-slate-800',
                rule: 'border-slate-400',
                tint: 'bg-slate-100',
            ),
        };
    }

}
