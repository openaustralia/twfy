{{-- The week's month and the months either side, with each sitting day linking to its week. Phones show only the week's month. --}}
@props(['week', 'query', 'houses'])
@php
$end = $week->start->copy()->addDays(6);
@endphp
<div class="border-0 border-b border-solid border-slate-200 pb-4">
<nav aria-label="Sitting months" class="mb-3 flex items-center justify-between gap-3">
@foreach (['previousMonth' => 'M15 6l-6 6 6 6', 'nextMonth' => 'M9 6l6 6-6 6'] as $direction => $path)
@php
$target = $week->{$direction};
$arrow = '<svg aria-hidden="true" focusable="false" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" class="block flex-none"><path d="' . $path . '"></path></svg>';
@endphp
@if ($target)
<a href="{{ $query(['week' => $target->toDateString()]) }}" class="inline-flex min-h-11 items-center gap-1.5 rounded border border-solid border-slate-300 bg-white px-3 text-sm font-semibold !text-slate-900 !no-underline hover:bg-slate-50 {{ $direction === 'nextMonth' ? 'text-right' : '' }}">{!! $direction === 'previousMonth' ? $arrow : '' !!}<span>{{ $direction === 'previousMonth' ? 'Previous month' : 'Next month' }}<span class="sr-only">, </span><span class="block text-xs font-medium text-slate-600">{{ $target->format('F Y') }}</span></span>{!! $direction === 'nextMonth' ? $arrow : '' !!}</a>
@else
<span></span>
@endif
@endforeach
</nav>
<div class="grid gap-x-8 gap-y-4 md:grid-cols-3">
@foreach ($week->months as $index => $month)
<x-debates.month :class="$index === 1 ? '' : 'hidden md:table'" :month="$month" :week="$week" :query="$query" :current="fn ($date): bool => $date->between($week->start, $end)" />
@endforeach
</div>
<x-debates.calendar-key class="!mt-3" :week="$week" :houses="$houses" />
</div>
