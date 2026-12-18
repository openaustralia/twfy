{{-- One month of a calendar of sitting days, each linking to its week. $current says which days to mark as the ones the page shows. --}}
@props(['month', 'week', 'query', 'current'])
@php
$days = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];
@endphp
<table {{ $attributes->class('!m-0 w-full border-collapse text-center text-sm') }}>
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
$shown = $current($date);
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
<span title="{{ $missing ? 'Expected to sit, but no debates are loaded' : 'Expected to sit' }}" class="box-border flex h-9 flex-col items-center justify-center rounded border-2 border-dashed {{ $missing ? 'border-red-700 font-bold text-red-800' : 'border-slate-400 text-slate-600' }} {{ $shown ? 'bg-slate-200' : '' }}">{{ $date->format('j') }}<span class="sr-only">{{ $missing ? ': expected to sit, but no debates are loaded' : ': expected to sit' }}</span></span>
@else
<span class="flex h-9 items-center justify-center rounded {{ $shown ? 'bg-slate-200 text-slate-700' : 'text-slate-400' }}">{{ $date->format('j') }}</span>
@endif
</td>
@endfor
</tr>
@endfor
</tbody>
</table>
