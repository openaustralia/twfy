@extends('layout.legacy')
@use('Illuminate\Support\Str')

@section('content')
<x-states.card>
<x-states.header :chamber="$chamber" :trail="[['Debates', null]]" :title="$chamber->title() . ' debates'">
<a href="{{ route('states.index') }}" class="!text-white !underline hover:!no-underline">State parliaments</a>
<span aria-hidden="true">&middot;</span>
<a href="{{ route('states.members', [$chamber->state()->value, $chamber->slug()]) }}" class="!text-white !underline hover:!no-underline">Members</a>
</x-states.header>

@php($years = $days->groupBy(fn (array $day): int => $day['date']->year))
@if ($years->count() > 1)
<nav aria-label="Years" class="flex flex-wrap gap-x-4 gap-y-2 text-base font-semibold">
@foreach ($years->keys() as $year)
<a href="#year-{{ $year }}" class="!text-teal-700 underline hover:!text-teal-900">{{ $year }}</a>
@endforeach
</nav>
@endif

<section aria-label="Sitting days" class="space-y-8">
@forelse ($years as $year => $yearDays)
<div id="year-{{ $year }}">
<h3 class="!m-0 !mb-2 text-xl font-bold text-slate-900">{{ $year }} <span class="text-base font-normal text-slate-500">({{ $yearDays->count() }} {{ Str::plural('sitting day', $yearDays->count()) }})</span></h3>
@foreach ($yearDays as $day)
<div class="flex flex-wrap items-center gap-x-4 gap-y-2 border-0 border-t border-solid border-slate-200 py-3 first:border-t-0">
<a href="{{ $day['url'] }}" class="w-56 font-semibold !text-teal-700 underline hover:!text-teal-900">{{ $day['date']->format('l j F Y') }}</a>
<span class="text-sm text-slate-500">{{ number_format($day['items']) }} items</span>
</div>
@endforeach
</div>
@empty
<p class="text-base text-slate-800">No {{ $chamber->title() }} debates have been loaded yet.</p>
@endforelse
</section>
</x-states.card>
@endsection
