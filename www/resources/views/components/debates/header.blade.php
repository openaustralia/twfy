{{-- The top of a debates page: breadcrumbs, whose date is the day's page unless this is it, then in its house's colours the flag, the house, a lead line with who spoke, and links to nearby pages, each a [label, url] pair. --}}
@props(['house', 'date', 'lead' => null, 'people' => [], 'trail' => [], 'links' => []])
@php
$theme = \OpenAustralia\TWFY\Http\HouseTheme::for($house->house);
$state = $house->state();
$crumbs = [
    ['Parliament debates', route('hansard', [], false)],
    ...($state ? [[$state->parliamentName(), route('hansard', ['state' => $state->value], false)]] : []),
    [$house->name, $house->yearUrl()],
    [$date->format('j F Y'), $trail === [] ? null : $house->dayUrl($date)],
    ...$trail,
];
$links[] = ['Sitting days in ' . $date->year, $house->yearUrl($date->year) . '#' . $date->format('F')];
@endphp
<div>
<x-debates.breadcrumbs class="mb-3" :crumbs="$crumbs" />
<div class="{{ $state?->manualReason() ? 'relative overflow-hidden ' : '' }}flex flex-wrap items-center justify-between gap-x-8 gap-y-4 rounded-lg {{ $theme->hero }} p-5 !text-white shadow-md md:p-8">
@if ($state?->manualReason())
<x-states.manual-ribbon :state="$state" />
@endif
<img class="h-20 w-40 flex-none rounded-md shadow-lg ring-1 ring-white/40 md:h-28 md:w-56" src="{{ $state?->flagUrl() ?? '/images/flags/au.svg' }}" alt="Flag of {{ $state?->title() ?? 'Australia' }}" width="224" height="112">
<div class="min-w-0 flex-[1_1_360px]">
<x-states.house-level class="!text-slate-300" :upper="$house->upper" />
<p class="!m-0 !mt-2 text-[clamp(26px,4vw,36px)] font-extrabold !leading-tight !text-white">{{ $house->title() }}</p>
@if ($lead || $people !== [])
<div class="mt-2 flex flex-wrap items-center gap-x-3 gap-y-2">
@if ($lead)
<p class="!m-0 text-base {{ $theme->label }}">{{ $lead }}</p>
@endif
@if ($people !== [])
<x-debates.faces size="small" :people="$people" :max="8" :label="count($people) . ' ' . (count($people) === 1 ? 'member' : 'members') . ' spoke'" />
@endif
</div>
@endif
</div>
<nav aria-labelledby="debate-links" class="w-full rounded-md bg-white/10 p-4 lg:w-72 lg:flex-none">
<h3 id="debate-links" class="!m-0 text-xs font-bold uppercase tracking-[0.08em] {{ $theme->label }}">Links</h3>
<ul class="!m-0 !mt-2 list-none space-y-2 !p-0 text-sm font-semibold">
@foreach ($links as [$label, $url])
<li class="!m-0"><a href="{{ $url }}" class="!text-white !underline hover:!no-underline">{{ $label }}</a></li>
@endforeach
</ul>
</nav>
</div>
@if ($state)
<x-states.manual-notice class="mt-4" :state="$state" />
@endif
</div>
