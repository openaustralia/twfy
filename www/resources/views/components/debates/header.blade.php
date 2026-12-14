{{-- The top of a federal debates page: breadcrumbs, then in its house's colours the flag, the house and title, what the page is, a lead line, and links to nearby pages. --}}
@props(['house', 'title', 'date', 'about', 'lead' => null, 'trail' => [], 'aside' => null])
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
<img class="h-20 w-40 flex-none rounded-md shadow-lg ring-1 ring-white/40 md:h-28 md:w-56" src="/images/flags/au.svg" alt="Flag of Australia" width="224" height="112">
<div class="min-w-0 flex-[1_1_360px]">
<x-states.house-level class="!text-slate-300" :upper="$upper" />
<h2 class="!m-0 !mt-2 text-[clamp(26px,4vw,36px)] font-extrabold !leading-tight !text-white">{{ $house->title() }}: {{ $title }}</h2>
<p class="!m-0 !mt-2 text-[17px] !text-white">{{ $about }}</p>
@if ($lead)
<p class="!m-0 !mt-1 text-base {{ $theme->label }}">{{ $lead }}</p>
@endif
@if ($slot->isNotEmpty())
<div class="mt-3 flex flex-wrap items-center gap-4 text-sm font-semibold">{{ $slot }}</div>
@endif
</div>
{{ $aside }}
</div>
</div>
