{{-- Links to the closest earlier and later weeks with a sitting, either side of the week shown. --}}
@props(['week', 'days', 'query', 'label'])
<nav aria-label="{{ $label }}" {{ $attributes->class('grid grid-cols-2 items-center gap-x-4 gap-y-2 py-3 md:flex md:justify-between') }}>
@foreach (['previous', 'next'] as $direction)
@if ($direction === 'next')
<div class="order-first col-span-2 text-center md:order-none">
<div class="text-[17px] font-bold text-slate-900">Week of {{ $week->start->format('j F Y') }}</div>
<div class="text-[13px] text-slate-600">{{ $days }} {{ \Illuminate\Support\Str::plural('sitting day', $days) }}</div>
</div>
@endif
@php($target = $week->{$direction})
@php($inner = '<span>' . ($direction === 'previous' ? 'Previous week' : 'Next week') . '<span class="block text-xs font-medium text-slate-600">' . e($target ? $target->copy()->startOfWeek()->format('j F Y') : 'None yet') . '</span></span>')
@php($arrow = '<svg aria-hidden="true" focusable="false" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" class="block flex-none"><path d="' . ($direction === 'previous' ? 'M15 6l-6 6 6 6' : 'M9 6l6 6-6 6') . '"></path></svg>')
@if ($target)
<a href="{{ $query(['week' => $target->toDateString()]) }}" rel="{{ $direction === 'previous' ? 'prev' : 'next' }}" class="inline-flex min-h-11 items-center gap-1.5 rounded border border-solid border-slate-300 bg-white px-3.5 text-[15px] font-semibold !text-slate-900 !no-underline hover:bg-slate-50 {{ $direction === 'next' ? 'justify-self-end text-right' : 'justify-self-start' }}">{!! $direction === 'previous' ? $arrow . $inner : $inner . $arrow !!}</a>
@else
<span aria-disabled="true" class="inline-flex min-h-11 items-center gap-1.5 rounded border border-solid border-slate-300 bg-white px-3.5 text-[15px] font-semibold text-slate-900 opacity-45 {{ $direction === 'next' ? 'justify-self-end text-right' : 'justify-self-start' }}">{!! $direction === 'previous' ? $arrow . $inner : $inner . $arrow !!}</span>
@endif
@endforeach
</nav>
