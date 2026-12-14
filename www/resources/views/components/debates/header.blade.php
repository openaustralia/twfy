{{-- The top of a federal debates page: breadcrumbs, then in its house's colours the house, the title, a lead line, and links to nearby pages. --}}
@props(['house', 'title', 'date', 'section' => null, 'lead' => null, 'trail' => [], 'aside' => null])
@php
$theme = \OpenAustralia\TWFY\Http\HouseTheme::for($house);
$upper = $house === \OpenAustralia\TWFY\Enums\House::Senate;
$crumbs = [
    ['Parliament debates', route('hansard', [], false)],
    [$house->title(), route('hansard', ['house' => $house->hansardKey()], false)],
    [$date->format('j F Y'), route('hansard', ['house' => $house->hansardKey(), 'week' => $date->toDateString()], false)],
    ...$trail,
];
@endphp
<div>
<x-debates.breadcrumbs class="mb-3" :crumbs="$crumbs" />
<div class="flex flex-wrap items-center justify-between gap-x-8 gap-y-4 rounded-lg {{ $theme->hero }} p-5 !text-white shadow-md md:p-8">
<span class="flex h-20 w-20 flex-none items-center justify-center rounded-md bg-white/10 ring-1 ring-white/40 md:h-28 md:w-28"><x-debates.house-icon :upper="$upper" :lower="!$upper" :size="56" /></span>
<div class="min-w-0 flex-[1_1_360px]">
<div class="flex flex-wrap items-center gap-x-3 gap-y-1">
<span class="inline-block rounded-full {{ $theme->chip }} px-3 py-0.5 text-xs font-bold uppercase tracking-[0.08em] !text-white">{{ $house->title() }}</span>
<x-states.house-level class="!text-slate-300" :upper="$upper" />
</div>
@if ($section)
<p class="!m-0 !mt-2 text-base font-semibold {{ $theme->label }}">{{ $section }}</p>
@endif
<h2 class="!m-0 !mt-2 text-[clamp(26px,4vw,36px)] font-extrabold !leading-tight !text-white">{{ $title }}</h2>
@if ($lead)
<p class="!m-0 !mt-2 text-[17px] {{ $theme->label }}">{{ $lead }}</p>
@endif
@if ($slot->isNotEmpty())
<div class="mt-3 flex flex-wrap items-center gap-4 text-sm font-semibold">{{ $slot }}</div>
@endif
</div>
{{ $aside }}
</div>
</div>
