{{-- The week's month and the months either side, with each sitting day linking to its week. Phones show only the week's month. --}}
@props(['week', 'query', 'houses'])
@php
$end = $week->start->copy()->addDays(6);
$days = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];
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
<table class="{{ $index === 1 ? '' : 'hidden md:table' }} !m-0 w-full border-collapse text-center text-sm">
<caption class="pb-2 text-left text-[15px] font-bold text-slate-900">{{ $month->format('F Y') }}</caption>
<thead>
<tr>
@foreach ($days as $name)
<th scope="col" class="!bg-transparent !p-0 pb-1 text-xs font-semibold text-slate-500"><abbr title="{{ $name }}" class="no-underline">{{ substr($name, 0, 1) }}</abbr></th>
@endforeach
</tr>
</thead>
<tbody>
@for ($monday = $month->copy()->startOfWeek(\Illuminate\Support\Carbon::MONDAY); $monday->lte($month->copy()->endOfMonth()); $monday->addWeek())
<tr>
@for ($offset = 0; $offset < 7; $offset++)
@php
$date = $monday->copy()->addDays($offset);
$sat = $week->calendar->get($date->toDateString(), []);
$shown = $date->between($week->start, $end);
@endphp
<td class="!p-0.5">
@if (!$date->isSameMonth($month))
@elseif ($sat !== [])
<a href="{{ $query(['week' => $date->toDateString()]) }}" @if ($shown) aria-current="date" @endif aria-label="{{ $date->format('l j F Y') }}: {{ implode(' and ', array_map(fn ($house): string => $house->short, $sat)) }} sat" class="flex h-9 flex-col items-center justify-center rounded font-bold !no-underline {{ $shown ? 'bg-[#26343b] !text-white' : 'bg-slate-100 !text-slate-900 hover:bg-slate-200' }}">
{{ $date->format('j') }}
<span aria-hidden="true" class="flex gap-0.5">
@foreach ($sat as $house)
<span class="block h-1.5 w-1.5 rounded-full {{ $house->upper ? 'bg-rose-400' : 'bg-teal-400' }}"></span>
@endforeach
</span>
</a>
@elseif ($week->expected->has($date->toDateString()))
@php($missing = $week->expected[$date->toDateString()])
<span title="{{ $missing ? 'Expected to sit, but no debates are loaded' : 'Expected to sit' }}" class="flex h-9 flex-col items-center justify-center rounded border-2 border-dashed {{ $missing ? 'border-red-700 font-bold text-red-800' : 'border-slate-400 text-slate-600' }} {{ $shown ? 'bg-slate-200' : '' }}">{{ $date->format('j') }}<span class="sr-only">{{ $missing ? ': expected to sit, but no debates are loaded' : ': expected to sit' }}</span></span>
@else
<span class="flex h-9 items-center justify-center rounded {{ $shown ? 'bg-slate-200 text-slate-700' : 'text-slate-400' }}">{{ $date->format('j') }}</span>
@endif
</td>
@endfor
</tr>
@endfor
</tbody>
</table>
@endforeach
</div>
<p aria-hidden="true" class="!m-0 !mt-3 flex flex-wrap items-center gap-x-5 gap-y-1 text-[13px] text-slate-600">
@foreach ($houses as $house)
<span class="inline-flex items-center gap-1.5"><span class="block h-2 w-2 rounded-full {{ $house->upper ? 'bg-rose-400' : 'bg-teal-400' }}"></span>{{ $house->short }} sat</span>
@endforeach
@if ($week->expected->contains(true))
<span class="inline-flex items-center gap-1.5"><span class="block h-3.5 w-3.5 rounded border-2 border-dashed border-red-700"></span>Expected to sit, no debates loaded</span>
@endif
@if ($week->expected->contains(false))
<span class="inline-flex items-center gap-1.5"><span class="block h-3.5 w-3.5 rounded border-2 border-dashed border-slate-400"></span>Expected to sit</span>
@endif
</p>
</div>
