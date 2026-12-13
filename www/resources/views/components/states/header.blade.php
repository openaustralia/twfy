{{-- The top of a State parliaments page: breadcrumbs, then in its state's colours the flag, the house, the title and a line of links to nearby pages, then any manual-only notice. --}}
@props(['title', 'chamber', 'section' => null, 'trail' => []])
@php($theme = \OpenAustralia\TWFY\Http\HouseTheme::for($chamber))
<div>
<x-states.breadcrumbs class="mb-3" :chamber="$chamber" :trail="$trail" />
<div class="relative flex flex-wrap items-center gap-x-8 gap-y-4 overflow-hidden rounded-lg {{ $theme->hero }} p-5 !text-white shadow-md md:p-8">
@if ($chamber->state()->manualReason())
<x-states.manual-ribbon :state="$chamber->state()" />
@endif
<img class="h-20 w-40 flex-none rounded-md shadow-lg ring-1 ring-white/40 md:h-28 md:w-56" src="{{ $chamber->state()->flagUrl() }}" alt="Flag of {{ $chamber->state()->title() }}" width="224" height="112">
<div class="min-w-0 flex-[1_1_360px]">
<div class="flex flex-wrap items-center gap-x-3 gap-y-1">
<span class="inline-block rounded-full {{ $theme->chip }} px-3 py-0.5 text-xs font-bold uppercase tracking-[0.08em] !text-white">{{ $chamber->title() }}</span>
<x-states.house-level class="!text-slate-300" :upper="$chamber->isUpperHouse()" />
</div>
@if ($section)
<p class="!m-0 !mt-2 text-base font-semibold {{ $theme->label }}">{{ $section }}</p>
@endif
<h2 class="!m-0 !mt-2 text-3xl font-bold leading-tight !text-white md:text-4xl">{{ $title }}</h2>
<div class="mt-3 flex flex-wrap items-center gap-4 text-sm font-semibold">{{ $slot }}</div>
</div>
</div>
<x-states.manual-notice class="mt-4" :state="$chamber->state()" />
</div>
