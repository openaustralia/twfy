@use('Illuminate\Support\Str')
@extends('layout.legacy')

@section('content')
@php
$url = fn (array $query): string => route('hansard', array_filter($query + ['state' => $state?->value, 'house' => $only?->key]));
$arrow = fn (string $path): string => '<svg aria-hidden="true" focusable="false" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" class="block flex-none"><path d="' . $path . '"></path></svg>';
@endphp
<x-states.card>
<nav aria-label="Show houses" class="flex w-fit flex-wrap gap-1 rounded-md bg-slate-100 p-1">
@foreach ([null, ...$federal] as $choice)
@php($current = !$state && $choice?->key === $only?->key)
<a href="{{ route('hansard', array_filter(['house' => $choice?->key, 'year' => $year->year])) }}" @if ($current) aria-current="page" @endif class="inline-flex min-h-10 items-center gap-2 rounded px-3.5 text-[15px] font-semibold !text-slate-900 !no-underline {{ $current ? 'bg-white shadow' : 'hover:bg-white/60' }}">
<x-debates.house-icon :upper="!$choice || $choice->upper" :lower="!$choice || !$choice->upper" />{{ $choice?->short ?? 'Both Federal houses' }}
</a>
@endforeach
@foreach ($states as $choice)
@if ($choice->isLoaded())
@php($current = $choice === $state)
<a href="{{ route('hansard', ['state' => $choice->value, 'year' => $year->year]) }}" @if ($current) aria-current="page" @endif title="{{ $choice->parliamentName() }}" class="inline-flex min-h-10 items-center gap-2 rounded px-3 text-[15px] font-semibold !text-slate-900 !no-underline {{ $current ? 'bg-white shadow' : 'hover:bg-white/60' }}">
<img src="{{ $choice->flagUrl() }}" alt="" width="24" height="12" class="h-3 w-6 flex-none rounded-sm">{{ $choice->abbreviation() }}<span class="sr-only">: {{ $choice->title() }}</span>
</a>
@else
<span title="{{ $choice->title() }}: debates not loaded yet" class="inline-flex min-h-10 items-center gap-2 px-3 text-[15px] font-semibold text-slate-500">
<img src="{{ $choice->flagUrl() }}" alt="" width="24" height="12" class="h-3 w-6 flex-none rounded-sm opacity-50 grayscale">{{ $choice->abbreviation() }}<span class="sr-only">: {{ $choice->title() }}, debates not loaded yet</span>
</span>
@endif
@endforeach
</nav>

<h2 class="!m-0 text-2xl font-extrabold leading-tight text-slate-900 md:text-3xl">{{ $title }}</h2>

@if ($state)
<x-states.manual-notice :state="$state" />
@endif

@isset($busiest)
<section aria-labelledby="busiest" class="flex flex-col gap-3">
<h3 id="busiest" class="!m-0 text-lg font-bold text-slate-900">Busiest debates in the last week of sittings</h3>
@if ($busiest)
<ol class="!m-0 flex list-none flex-col gap-2 !p-0">
@foreach ($busiest as $debate)
<li class="!m-0"><a href="{{ $debate['url'] }}" class="font-semibold">{{ $debate['title'] }}</a>
<span class="text-sm text-slate-600">@if ($debate['proceeding']){{ $debate['proceeding'] }}, @endif{{ $debate['date']->format('j F Y') }}, {{ $debate['speeches'] }} {{ Str::plural('speech', $debate['speeches']) }}</span></li>
@endforeach
</ol>
@else
<p class="!m-0 text-slate-600">No debates yet.</p>
@endif
<p class="!m-0 text-sm"><a href="{{ $rss }}">RSS feed of the most recent debates</a></p>
</section>
@endisset

<nav aria-label="Years" class="flex flex-wrap items-center justify-between gap-3 border-0 border-b-2 border-solid border-slate-200 pb-3">
@if ($year->previous())
<a href="{{ $url(['year' => $year->previous()]) }}" class="inline-flex min-h-11 items-center gap-1.5 rounded border border-solid border-slate-300 bg-white px-3 text-sm font-semibold !text-slate-900 !no-underline hover:bg-slate-50">{!! $arrow('M15 6l-6 6 6 6') !!}<span class="sr-only">Previous year, </span>{{ $year->previous() }}</a>
@else
<span></span>
@endif
@if ($year->years->count() > 1)
<div class="flex items-center gap-2">
<span aria-hidden="true" class="text-sm font-semibold text-slate-700">Jump to year</span>
<details class="relative">
<summary class="inline-flex min-h-11 cursor-pointer list-none items-center gap-1 rounded border border-solid border-slate-300 px-3.5 font-semibold [&::-webkit-details-marker]:hidden"><span class="sr-only">Jump to year, showing </span>{{ $year->year }} <span aria-hidden="true">▾</span></summary>
<ul class="absolute right-0 z-10 !m-0 !mt-1 max-h-72 list-none overflow-y-auto rounded border border-solid border-slate-300 bg-white !p-1 shadow-lg">
@foreach ($year->years as $each => $latest)
<li class="!m-0"><a href="{{ $url(['year' => $each]) }}" @if ($each === $year->year) aria-current="page" @endif class="block rounded px-4 py-2 font-semibold !text-slate-900 !no-underline hover:bg-slate-100">{{ $each }}</a></li>
@endforeach
</ul>
</details>
</div>
@endif
@if ($year->next())
<a href="{{ $url(['year' => $year->next()]) }}" class="inline-flex min-h-11 items-center gap-1.5 rounded border border-solid border-slate-300 bg-white px-3 text-sm font-semibold !text-slate-900 !no-underline hover:bg-slate-50"><span class="sr-only">Next year, </span>{{ $year->next() }}{!! $arrow('M9 6l6 6-6 6') !!}</a>
@else
<span></span>
@endif
</nav>

<div class="grid gap-x-8 gap-y-6 sm:grid-cols-2 lg:grid-cols-3">
@foreach ($year->months as $month)
<x-debates.month class="scroll-mt-4" :id="$month->format('F')" :month="$month" :week="$year" :current="fn ($date): bool => $date->isToday()" :link="fn ($date, $house): string => $house->dayUrl($date)" />
@endforeach
</div>
<x-debates.calendar-key :week="$year" :houses="$only ? [$only] : $houses" />
</x-states.card>
@endsection
