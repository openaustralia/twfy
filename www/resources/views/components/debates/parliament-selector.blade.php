@props(['federal', 'states', 'only', 'state', 'link'])
{{-- Picks the federal houses or a state's parliament. $link gives the address for a house (or null) and a state (or null). --}}
<nav aria-label="Show houses" class="flex w-fit flex-wrap gap-1 rounded-md bg-slate-100 p-1">
@foreach ([null, ...$federal] as $choice)
@php($current = !$state && $choice?->key === $only?->key)
<a href="{{ $link($choice, null) }}" @if ($current) aria-current="page" @endif class="inline-flex min-h-10 items-center gap-2 rounded px-3.5 text-[15px] font-semibold !text-slate-900 !no-underline {{ $current ? 'bg-white shadow' : 'hover:bg-white/60' }}">
<x-debates.house-icon :upper="!$choice || $choice->upper" :lower="!$choice || !$choice->upper" />{{ $choice?->short ?? 'Both Federal houses' }}
</a>
@endforeach
@foreach ($states as $choice)
@if ($choice->isLoaded())
@php($current = $choice === $state)
<a href="{{ $link(null, $choice) }}" @if ($current) aria-current="page" @endif title="{{ $choice->parliamentName() }}" class="inline-flex min-h-10 items-center gap-2 rounded px-3 text-[15px] font-semibold !text-slate-900 !no-underline {{ $current ? 'bg-white shadow' : 'hover:bg-white/60' }}">
<img src="{{ $choice->flagUrl() }}" alt="" width="24" height="12" class="h-3 w-6 flex-none rounded-sm">{{ $choice->abbreviation() }}<span class="sr-only">: {{ $choice->title() }}</span>
</a>
@else
<span title="{{ $choice->title() }}: debates not loaded yet" class="inline-flex min-h-10 items-center gap-2 px-3 text-[15px] font-semibold text-slate-500">
<img src="{{ $choice->flagUrl() }}" alt="" width="24" height="12" class="h-3 w-6 flex-none rounded-sm opacity-50 grayscale">{{ $choice->abbreviation() }}<span class="sr-only">: {{ $choice->title() }}, debates not loaded yet</span>
</span>
@endif
@endforeach
</nav>
