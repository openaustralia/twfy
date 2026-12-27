{{-- The top of a State parliaments page: breadcrumbs, then in its state's colours the flag, the house (or the parliament, on a page for both), the title, a lead line, and links to nearby pages, below or beside it. --}}
@props(['title', 'chamber' => null, 'state' => null, 'section' => null, 'lead' => null, 'trail' => [], 'aside' => null])
@php
$state ??= $chamber->state();
$theme = \OpenAustralia\TWFY\Http\HouseTheme::forState($state);
@endphp
<div>
<x-states.breadcrumbs class="mb-3" :chamber="$chamber" :state="$state" :trail="$trail" />
<div class="relative flex flex-wrap items-center justify-between gap-x-8 gap-y-4 overflow-hidden rounded-lg {{ $theme->hero }} p-5 !text-white shadow-md md:p-8">
@if ($state->manualReason())
<x-states.manual-ribbon :state="$state" />
@endif
<img class="h-20 w-40 flex-none rounded-md shadow-lg ring-1 ring-white/40 md:h-28 md:w-56" src="{{ $state->flagUrl() }}" alt="Flag of {{ $state->title() }}" width="224" height="112">
<div class="min-w-0 flex-[1_1_360px]">
<div class="flex flex-wrap items-center gap-x-3 gap-y-1">
<span class="inline-block rounded-full {{ $theme->chip }} px-3 py-0.5 text-xs font-bold uppercase tracking-[0.08em] !text-white">{{ $chamber ? $chamber->title() : $state->parliamentName() }}</span>
@if ($chamber)
<x-states.house-level class="!text-slate-300" :upper="$chamber->isUpperHouse()" />
@endif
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
<x-states.manual-notice class="mt-4" :state="$state" />
</div>
